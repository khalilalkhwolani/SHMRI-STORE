<?php

namespace App\Services;

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Notifications\NewOrderAdminNotification;
use App\Notifications\OrderConfirmationGuestNotification;
use App\Support\Money;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guest checkout. Totals are computed server-side only (client-sent prices
 * are ignored), stock is reserved atomically (order row + product rows
 * locked in id order, whole order rejected if any line is short), and
 * idempotency is bound to the actor session scope + content fingerprint.
 */
class CheckoutService
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly CartService $cart,
        private readonly InventoryService $inventory,
        private readonly GuestOrderAccess $guestAccess,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Quote from server data only, disclosing shipping/tax before confirm.
     * `shipping_fee` is null (and `shipping_available` false) while a
     * delivery zone still has to be chosen or has no approved fee: the
     * page must ask for a zone instead of showing a silent zero.
     * Changing the zone re-quotes server-side; the client never computes.
     *
     * @return array{subtotal: string, shipping_fee: ?string, shipping_available: bool, shipping_message: ?string, free_delivery: bool, delivery_time_text: ?string, tax_amount: string, tax_rate_percent: ?string, prices_include_tax: bool, tax_enabled: bool, total: string}
     */
    public function quote(Session $session, string $fulfillmentMethod, ?string $shippingZone): array
    {
        $detailed = $this->cart->detailed($session);
        $subtotalMinor = Money::toMinor($detailed['subtotal']);
        $shippingMessage = null;
        try {
            $shipping = $this->resolveShipping($fulfillmentMethod, $shippingZone, $subtotalMinor);
            $shippingMinor = $shipping['fee_minor'];
            $available = true;
        } catch (ValidationException $exception) {
            $shipping = ['fee_minor' => 0, 'free_delivery' => false, 'delivery_time_text' => null];
            $shippingMinor = 0;
            $available = false;
            // The exact server reason (other area / fee pending / …) so
            // the page explains instead of showing a silent zero.
            $shippingMessage = $exception->validator->errors()->first('shipping_zone')
                ?: $exception->validator->errors()->first('fulfillment_method')
                ?: null;
        }
        [$taxMinor, $rate, $includeTax, $taxEnabled] = $this->taxMinor($subtotalMinor);
        $totalMinor = $subtotalMinor + $shippingMinor + ($includeTax ? 0 : $taxMinor);

        return [
            'subtotal' => Money::toDecimal($subtotalMinor),
            'shipping_fee' => $available ? Money::toDecimal($shippingMinor) : null,
            'shipping_available' => $available,
            'shipping_message' => $shippingMessage,
            'free_delivery' => $available && $shipping['free_delivery'],
            'delivery_time_text' => $shipping['delivery_time_text'],
            'tax_amount' => Money::toDecimal($taxMinor),
            'tax_rate_percent' => $rate,
            'prices_include_tax' => $includeTax,
            'tax_enabled' => $taxEnabled,
            'total' => Money::toDecimal($totalMinor),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated guest data
     * @return array{order: Order, guest_token: ?string, duplicate: bool}
     */
    public function placeOrder(Session $session, array $data, string $idempotencyKey): array
    {
        if (! $this->settings->salesEnabled()) {
            throw ValidationException::withMessages(['checkout' => 'البيع المباشر غير مفعّل حاليًا.']);
        }

        $scopeHash = hash('sha256', 'session:'.$session->getId());
        $keyHash = hash('sha256', $idempotencyKey);
        $fingerprint = $this->fingerprint($session, $data);

        $existing = Order::query()
            ->where('idempotency_scope_hash', $scopeHash)
            ->where('idempotency_key_hash', $keyHash)
            ->first();
        if ($existing !== null) {
            // Retry after a successful checkout cleared the cart: the cart
            // can no longer prove content, so verify the submitted data
            // against the stored order instead of rejecting the replay.
            return $this->cart->raw($session) === []
                ? $this->duplicateResultAfterCartClear($existing, $data)
                : $this->duplicateResult($existing, $fingerprint);
        }

        $detailed = $this->cart->detailed($session);
        if ($detailed['lines'] === []) {
            throw ValidationException::withMessages(['cart' => 'السلة فارغة.']);
        }
        if ($detailed['has_issues']) {
            throw ValidationException::withMessages(['cart' => 'بعض بنود السلة لم تعد متاحة؛ راجع السلة قبل التأكيد.']);
        }
        // Price changes are disclosed, never silently confirmed.
        if ($detailed['has_price_changes'] && empty($data['price_change_acknowledged'])) {
            throw ValidationException::withMessages([
                'price_change' => 'تغيّر سعر بعض المنتجات منذ إضافتها للسلة. راجع الأسعار المحدثة ووافق عليها صراحة قبل التأكيد.',
            ]);
        }

        $methodKeys = array_column($this->settings->paymentMethods(), 'key');
        // Internal test double: accepted only inside the automated test
        // environment when explicitly enabled there. In local/production
        // customer flows an unconfigured electronic method is rejected.
        if (app()->environment('testing') && $this->settings->fakePaymentEnabled()) {
            $methodKeys[] = 'fake';
        }
        if (! in_array($data['payment_method'] ?? '', $methodKeys, true)) {
            throw ValidationException::withMessages(['payment_method' => 'طريقة دفع غير متاحة حاليًا.']);
        }
        $this->assertFulfillmentAvailable($data['fulfillment_method'], $data['shipping_zone'] ?? null);

        $minimum = $this->settings->get('minimum_order_amount');
        if ($minimum !== null && Money::toMinor($detailed['subtotal']) < Money::toMinor((string) $minimum)) {
            throw ValidationException::withMessages(['cart' => 'الحد الأدنى للطلب '.$minimum.' ر.س.']);
        }

        // Prices/total the customer just approved (server-computed). They
        // are re-verified INSIDE the transaction after product rows are
        // locked, so a price change between this check and the lock can
        // never silently change what the customer agreed to pay.
        $approvedPriceMinor = [];
        foreach ($detailed['lines'] as $line) {
            $approvedPriceMinor[(string) $line['key']] = Money::toMinor($line['unit_price']);
        }
        $approvedSubtotalMinor = Money::toMinor($detailed['subtotal']);
        $approvedShippingMinor = $this->resolveShipping(
            $data['fulfillment_method'], $data['shipping_zone'] ?? null, $approvedSubtotalMinor
        )['fee_minor'];
        [$approvedTaxMinor, , $approvedIncludeTax] = $this->taxMinor($approvedSubtotalMinor);
        $approvedTotalMinor = $approvedSubtotalMinor + $approvedShippingMinor
            + ($approvedIncludeTax ? 0 : $approvedTaxMinor);

        try {
            $order = DB::transaction(function () use ($session, $data, $scopeHash, $keyHash, $fingerprint, $approvedPriceMinor, $approvedTotalMinor): Order {
                $items = $this->cart->raw($session);
                $productIds = collect(array_column($items, 'product_id'))->unique()->sort()->values();
                // Lock product rows in ascending id order; verify every line
                // before reserving any (all-or-nothing). Sale-unit rows are
                // locked too so a concurrent price/factor edit cannot slip
                // between approval and reservation (ADR-020).
                $products = Product::query()->whereIn('id', $productIds)->orderBy('id')
                    ->lockForUpdate()->get()->keyBy('id');
                $unitIds = collect(array_column($items, 'sale_unit_id'))->filter()->unique()->sort()->values();
                $units = $unitIds->isEmpty()
                    ? collect()
                    : ProductSaleUnit::query()->whereIn('id', $unitIds)->orderBy('id')
                        ->lockForUpdate()->get()->keyBy('id');

                // Resolve + validate every line first, aggregating the base
                // quantity per product: the same product bought in two sale
                // units shares one stock balance and must fit together.
                $resolved = [];
                $baseDemand = [];
                $subtotalMinor = 0;
                foreach ($items as $key => $item) {
                    $product = $products->get($item['product_id']);
                    if ($product === null || ! $product->isPurchasable()) {
                        throw ValidationException::withMessages(['cart' => 'منتج في السلة لم يعد متاحًا للشراء المباشر.']);
                    }
                    $unit = $item['sale_unit_id'] !== null ? $units->get($item['sale_unit_id']) : null;
                    if ($item['sale_unit_id'] !== null
                        && ($unit === null || (int) $unit->product_id !== (int) $product->id || ! $unit->isSellable())) {
                        throw ValidationException::withMessages([
                            'cart' => $unit?->notSellableReason() ?? 'وحدة بيع في السلة لم تعد متاحة؛ راجع السلة قبل التأكيد.',
                        ]);
                    }
                    if ($item['sale_unit_id'] === null && $product->hasSaleUnits()) {
                        throw ValidationException::withMessages(['cart' => 'اختر وحدة بيع لكل منتج في السلة قبل التأكيد.']);
                    }
                    $quantityIssue = $unit !== null
                        ? $unit->quantityIssue((int) $item['quantity'], $product->name)
                        : $product->quantityIssue((int) $item['quantity']);
                    if ($quantityIssue !== null) {
                        throw ValidationException::withMessages(['quantity' => $quantityIssue]);
                    }
                    $unitMinor = $unit !== null
                        ? Money::toMinor((string) $unit->price)
                        : Money::toMinor((string) $product->price);
                    // Re-validate the approved unit price on the LOCKED row.
                    if (($approvedPriceMinor[(string) $key] ?? null) !== $unitMinor) {
                        throw ValidationException::withMessages([
                            'price_change' => 'تغيّر سعر «'.$product->name.'» أثناء تأكيد الطلب. راجع الأسعار المحدثة ووافق عليها صراحة قبل التأكيد؛ لم يُنشأ الطلب.',
                        ]);
                    }
                    $factor = $unit !== null ? (int) $unit->conversion_factor : 1;
                    $baseDemand[$product->id] = ($baseDemand[$product->id] ?? 0)
                        + $factor * (int) $item['quantity'];
                    $subtotalMinor += $unitMinor * (int) $item['quantity'];
                    $resolved[$key] = [
                        'product' => $product, 'unit' => $unit,
                        'quantity' => (int) $item['quantity'],
                        'factor' => $factor, 'unit_minor' => $unitMinor,
                    ];
                }
                foreach ($baseDemand as $productId => $baseQuantity) {
                    $product = $products->get($productId);
                    if ($baseQuantity > $product->availableQuantity()) {
                        throw ValidationException::withMessages([
                            'stock' => 'الكمية المتاحة من «'.$product->name.'» لا تكفي؛ لم يُنشأ الطلب ولم يُحجز أي بند.',
                        ]);
                    }
                }

                $shipping = $this->resolveShipping($data['fulfillment_method'], $data['shipping_zone'] ?? null, $subtotalMinor);
                $shippingMinor = $shipping['fee_minor'];
                [$taxMinor, $rate, $includeTax] = $this->taxMinor($subtotalMinor);
                $totalMinor = $subtotalMinor + $shippingMinor + ($includeTax ? 0 : $taxMinor);
                // Re-validate the approved total (prices + shipping + tax)
                // inside the transaction, not only before it.
                if ($totalMinor !== $approvedTotalMinor) {
                    throw ValidationException::withMessages([
                        'price_change' => 'تغيّر إجمالي الطلب أثناء التأكيد. راجع المبلغ المحدث ووافق عليه صراحة قبل التأكيد؛ لم يُنشأ الطلب.',
                    ]);
                }

                $order = Order::query()->create([
                    'public_reference' => $this->newPublicReference(),
                    'guest_name' => $data['guest_name'],
                    'guest_phone' => GuestOrderAccess::normalizePhone($data['guest_phone']),
                    'guest_email' => $data['guest_email'] ?? null,
                    'guest_city' => $data['guest_city'] ?? null,
                    'guest_address' => $data['guest_address'] ?? null,
                    'guest_notes' => $data['guest_notes'] ?? null,
                    'fulfillment_method' => $data['fulfillment_method'],
                    'shipping_zone' => $shipping['zone_name'],
                    'delivery_zone_id' => $shipping['zone_id'],
                    'status' => 'pending',
                    'payment_status' => 'unpaid',
                    'fulfillment_status' => 'unfulfilled',
                    'return_status' => 'none',
                    'reservation_status' => 'active',
                    'payment_method' => $data['payment_method'],
                    'currency' => (string) $this->settings->get('currency', 'SAR'),
                    'subtotal' => Money::toDecimal($subtotalMinor),
                    'shipping_fee' => Money::toDecimal($shippingMinor),
                    'free_delivery_applied' => $shipping['free_delivery'],
                    'delivery_time_snapshot' => $shipping['delivery_time_text'],
                    'tax_amount' => Money::toDecimal($taxMinor),
                    'tax_rate_percent' => $rate,
                    'prices_include_tax' => $includeTax,
                    'total' => Money::toDecimal($totalMinor),
                    'reservation_expires_at' => now()->addMinutes(max(1, (int) $this->settings->get('reservation_expiry_minutes', 60))),
                    'idempotency_scope_hash' => $scopeHash,
                    'idempotency_key_hash' => $keyHash,
                    'content_fingerprint' => $fingerprint,
                    'is_presentation' => $products->contains(fn (Product $p): bool => (bool) $p->is_presentation),
                    'policy_accepted_at' => now(),
                    'policy_text_snapshot' => $this->settings->get('checkout_policy_text'),
                ]);

                foreach ($resolved as $line) {
                    $product = $line['product'];
                    $unit = $line['unit'];
                    $order->items()->create([
                        'product_id' => $product->id,
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'unit_label' => $unit?->name ?? $product->unit_label,
                        'sale_unit_id' => $unit?->id,
                        'sale_unit_name' => $unit?->name,
                        'conversion_factor' => $line['factor'],
                        'base_quantity' => $line['factor'] * $line['quantity'],
                        'unit_price' => Money::toDecimal($line['unit_minor']),
                        'quantity' => $line['quantity'],
                        'line_total' => Money::toDecimal($line['unit_minor'] * $line['quantity']),
                    ]);
                }
                // One reservation per product, in base units, id order.
                foreach ($productIds as $productId) {
                    $this->inventory->reserveForOrder(
                        $products->get($productId), $baseDemand[$productId], $order
                    );
                }

                return $order;
            });
        } catch (QueryException $e) {
            // Concurrent duplicate submission lost the unique-index race:
            // return the winner instead of creating a second order/reservation.
            $winner = Order::query()
                ->where('idempotency_scope_hash', $scopeHash)
                ->where('idempotency_key_hash', $keyHash)
                ->first();
            if ($winner !== null) {
                return $this->duplicateResult($winner, $fingerprint);
            }
            throw $e;
        }

        $guestToken = $this->guestAccess->issue($order);
        $this->cart->clear($session);
        $this->audit->log('order.created', $order, null, [
            'public_reference' => $order->public_reference,
            'total' => (string) $order->total,
            'payment_method' => $order->payment_method,
        ]);
        $this->notify($order);

        return ['order' => $order->fresh(['items']), 'guest_token' => $guestToken, 'duplicate' => false];
    }

    /**
     * @return array{order: Order, guest_token: ?string, duplicate: bool}
     */
    private function duplicateResult(Order $existing, string $fingerprint): array
    {
        if (! hash_equals((string) $existing->content_fingerprint, $fingerprint)) {
            throw ValidationException::withMessages([
                'idempotency' => 'مفتاح عدم التكرار مستخدم لطلب مختلف المحتوى؛ حدّث الصفحة وحاول مجددًا.',
            ]);
        }

        return ['order' => $existing->load('items'), 'guest_token' => null, 'duplicate' => true];
    }

    /**
     * Replay with an emptied cart (the normal retry after success): the
     * submitted guest/fulfillment/payment data must match the stored order
     * exactly, otherwise the key is being reused for different content.
     * Scope is still the session hash, so no other session's order leaks.
     *
     * @param  array<string, mixed>  $data
     * @return array{order: Order, guest_token: ?string, duplicate: bool}
     */
    private function duplicateResultAfterCartClear(Order $existing, array $data): array
    {
        $normalize = fn (mixed $value): string => trim((string) ($value ?? ''));
        $matches = $normalize($data['guest_name'] ?? null) === $normalize($existing->guest_name)
            && GuestOrderAccess::normalizePhone((string) ($data['guest_phone'] ?? '')) === (string) $existing->guest_phone
            && mb_strtolower($normalize($data['guest_email'] ?? null)) === mb_strtolower($normalize($existing->guest_email))
            && $normalize($data['guest_city'] ?? null) === $normalize($existing->guest_city)
            && $normalize($data['guest_address'] ?? null) === $normalize($existing->guest_address)
            && $normalize($data['guest_notes'] ?? null) === $normalize($existing->guest_notes)
            && $normalize($data['fulfillment_method'] ?? null) === (string) $existing->fulfillment_method
            && $normalize($data['shipping_zone'] ?? null) === $normalize($existing->shipping_zone)
            && $normalize($data['payment_method'] ?? null) === $normalize($existing->payment_method);
        if (! $matches) {
            throw ValidationException::withMessages([
                'idempotency' => 'مفتاح عدم التكرار مستخدم لطلب مختلف المحتوى؛ حدّث الصفحة وحاول مجددًا.',
            ]);
        }

        return ['order' => $existing->load('items'), 'guest_token' => null, 'duplicate' => true];
    }

    /**
     * Content fingerprint over every commercially material input: lines
     * (product, quantity, price the customer saw), guest identity/contact/
     * address/notes, fulfillment method + shipping zone (which determine
     * the shipping fee), and payment method. Shipping fee, tax and total
     * are server-derived from these inputs and snapshotted on the order.
     *
     * @param  array<string, mixed>  $data
     */
    private function fingerprint(Session $session, array $data): string
    {
        $items = $this->cart->raw($session);
        ksort($items);
        $lines = [];
        foreach ($items as $item) {
            $lines[] = $item['product_id'].':'.($item['sale_unit_id'] ?? 0).':'
                .(int) $item['quantity'].':'.Money::toMinor($item['price_at_add'] ?? null);
        }
        $normalize = fn (mixed $value): string => trim((string) ($value ?? ''));

        return hash('sha256', implode('|', [
            implode(',', $lines),
            $normalize($data['guest_name'] ?? null),
            GuestOrderAccess::normalizePhone((string) ($data['guest_phone'] ?? '')),
            mb_strtolower($normalize($data['guest_email'] ?? null)),
            $normalize($data['guest_city'] ?? null),
            $normalize($data['guest_address'] ?? null),
            $normalize($data['guest_notes'] ?? null),
            (string) ($data['fulfillment_method'] ?? ''),
            (string) ($data['shipping_zone'] ?? ''),
            (string) ($data['payment_method'] ?? ''),
        ]));
    }

    private function newPublicReference(): string
    {
        do {
            $reference = 'SHM-'.strtoupper(Str::random(10));
        } while (Order::query()->where('public_reference', $reference)->exists());

        return $reference;
    }

    private function assertFulfillmentAvailable(string $method, ?string $zone): void
    {
        if ($method === 'pickup' && ! (bool) $this->settings->get('pickup_enabled', false)) {
            throw ValidationException::withMessages(['fulfillment_method' => 'الاستلام من المتجر غير مفعّل حاليًا.']);
        }
        if ($method === 'delivery' && ! (bool) $this->settings->get('delivery_enabled', false)) {
            throw ValidationException::withMessages(['fulfillment_method' => 'التوصيل غير مفعّل حاليًا.']);
        }
        // Zone/fee validity is enforced by resolveShipping() below.
    }

    /**
     * Resolve the delivery fee server-side. Rules (docs/BUSINESS-RULES.md,
     * ADR-018):
     * - Pickup is always free of delivery fees and always the alternative.
     * - Announced delivery areas are the active `delivery_zones` rows
     *   (owner-approved: الحمدانية، الرحيلي، أبحر، الريان). Delivery to
     *   any other area — the «منطقة أخرى» sentinel, an unknown name, or
     *   an inactive zone, even if the request is tampered with — is
     *   rejected with «قريباً ستكون متاحة» and a pickup/contact pointer.
     * - An announced zone whose fee is not approved yet (`fee = NULL`)
     *   is listed but cannot complete a delivery order until the
     *   merchant approves a fee; missing fee is never priced 0/free.
     * - With no zones configured, only an approved flat `delivery_fee`
     *   setting may price delivery (and only when no zone name is
     *   submitted); if neither exists, delivery is unavailable rather
     *   than silently free.
     * - Free delivery: enabled in settings AND products subtotal strictly
     *   above the threshold (500.00 exactly does not qualify) AND the zone
     *   is marked included. Basis = products subtotal before delivery fee
     *   and before tax.
     *
     * @return array{fee_minor: int, free_delivery: bool, zone_id: ?int, zone_name: ?string, delivery_time_text: ?string}
     */
    private function resolveShipping(string $method, ?string $zoneName, int $subtotalMinor): array
    {
        if ($method !== 'delivery') {
            return ['fee_minor' => 0, 'free_delivery' => false, 'zone_id' => null,
                'zone_name' => null, 'delivery_time_text' => null];
        }
        if (! (bool) $this->settings->get('delivery_enabled', false)) {
            throw ValidationException::withMessages(['fulfillment_method' => 'التوصيل غير مفعّل حاليًا.']);
        }

        $freeEnabled = (bool) $this->settings->get('free_delivery_enabled', false);
        $threshold = $this->settings->get('free_delivery_threshold');
        $aboveThreshold = $freeEnabled && $threshold !== null && $threshold !== ''
            && $subtotalMinor > Money::toMinor((string) $threshold);

        $zoneName = $zoneName === null ? null : trim($zoneName);

        // «منطقة أخرى — قريباً ستكون متاحة»: never a delivery destination.
        if ($zoneName === DeliveryZone::OTHER_AREA_VALUE) {
            throw ValidationException::withMessages([
                'shipping_zone' => 'التوصيل إلى منطقتك قريباً ستكون متاحة؛ حاليًا يمكنك الاستلام من المتجر أو التواصل مع المؤسسة.',
            ]);
        }

        if ($this->settings->hasActiveDeliveryZones()) {
            $zone = $zoneName === null || $zoneName === '' ? null
                : DeliveryZone::query()->where('name', $zoneName)->first();
            if ($zone === null || ! $zone->is_active) {
                throw ValidationException::withMessages([
                    'shipping_zone' => $zoneName === null || $zoneName === ''
                        ? 'اختر منطقة التوصيل من المناطق المتاحة، أو اختر الاستلام من المتجر.'
                        : 'التوصيل إلى هذه المنطقة قريباً ستكون متاحة؛ حاليًا يمكنك الاستلام من المتجر أو التواصل مع المؤسسة.',
                ]);
            }
            if ($zone->fee === null) {
                throw ValidationException::withMessages([
                    'shipping_zone' => 'منطقة '.$zone->name.' من مناطق التوصيل المعلنة، لكن رسم التوصيل إليها لم يُعتمد بعد؛ لا يمكن إتمام التوصيل إليها حاليًا — اختر الاستلام من المتجر أو تواصل مع المؤسسة.',
                ]);
            }
            $free = $aboveThreshold && (bool) $zone->free_delivery_included;

            return [
                'fee_minor' => $free ? 0 : Money::toMinor((string) $zone->fee),
                'free_delivery' => $free,
                'zone_id' => $zone->id,
                'zone_name' => $zone->name,
                'delivery_time_text' => $zone->delivery_time_text ?? $this->settings->get('delivery_time_text'),
            ];
        }

        // No announced zones: a submitted zone name is by definition not
        // an approved delivery area, flat fee or not.
        if ($zoneName !== null && $zoneName !== '') {
            throw ValidationException::withMessages([
                'shipping_zone' => 'التوصيل إلى هذه المنطقة قريباً ستكون متاحة؛ حاليًا يمكنك الاستلام من المتجر أو التواصل مع المؤسسة.',
            ]);
        }

        $flatFee = $this->settings->get('delivery_fee');
        if ($flatFee === null || $flatFee === '') {
            throw ValidationException::withMessages([
                'shipping_zone' => 'التوصيل غير متاح حاليًا: لا توجد منطقة توصيل أو رسم توصيل معتمد.',
            ]);
        }

        return [
            'fee_minor' => $aboveThreshold ? 0 : Money::toMinor((string) $flatFee),
            'free_delivery' => $aboveThreshold,
            'zone_id' => null,
            'zone_name' => null,
            'delivery_time_text' => $this->settings->get('delivery_time_text'),
        ];
    }

    /**
     * @return array{int, ?string, bool, bool} tax minor, rate, includeTax, enabled
     */
    private function taxMinor(int $subtotalMinor): array
    {
        $enabled = (bool) $this->settings->get('tax_enabled', false);
        $rate = $this->settings->get('tax_rate_percent');
        $includeTax = (bool) $this->settings->get('prices_include_tax', false);
        if (! $enabled || $rate === null || $rate === '') {
            return [0, null, $includeTax, false];
        }
        $rate = number_format((float) $rate, 2, '.', '');
        $tax = $includeTax
            ? Money::includedPercent($subtotalMinor, $rate)
            : Money::percentOf($subtotalMinor, $rate);

        return [$tax, $rate, $includeTax, true];
    }

    private function notify(Order $order): void
    {
        // Development channels only (log/array mailer) until a real provider
        // is configured; failures never break checkout. No guest token is
        // ever included in a notification.
        try {
            $adminEmail = $this->settings->get('admin_notification_email')
                ?? $this->settings->get('contact_email');
            if (is_string($adminEmail) && $adminEmail !== '') {
                Notification::route('mail', $adminEmail)->notify(new NewOrderAdminNotification($order));
            }
            if ($order->guest_email) {
                Notification::route('mail', $order->guest_email)->notify(new OrderConfirmationGuestNotification($order));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
