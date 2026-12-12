<?php

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderService;
use App\Services\Payments\PaymentLedgerService;
use App\Services\Payments\PaymentService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function dlvEnableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales',
        'sales_enabled' => true,
        'pickup_enabled' => true,
        'delivery_enabled' => true,
        'cod_enabled' => true,
    ], $extra));
}

function dlvProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'fixed',
        'price' => '100.00',
        'stock_quantity' => 10,
    ], $attributes));
}

function dlvPayload(array $overrides = []): array
{
    return array_merge([
        'guest_name' => 'عميل تجريبي',
        'guest_phone' => '0501234567',
        'guest_email' => 'guest@example.test',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], $overrides);
}

function dlvSession(Product $product, int $quantity = 1): Store
{
    $session = new Store('dlv-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, $quantity);

    return $session;
}

function dlvOrder(string $price = '100.00', array $payload = [], array $productAttrs = []): Order
{
    $product = dlvProduct(array_merge(['price' => $price], $productAttrs));

    return app(CheckoutService::class)->placeOrder(
        dlvSession($product), dlvPayload($payload), 'dlv-'.uniqid(),
    )['order'];
}

// ---------- Stage 5: zones, fees, free delivery ----------

it('free delivery boundary is strict: 499.99 and 500.00 pay the fee, 500.01 is free in an included zone', function (): void {
    dlvEnableSales(); // free delivery on, threshold 500.00 by default
    DeliveryZone::query()->create([
        'name' => 'داخل المدينة', 'fee' => '25.00', 'is_active' => true,
        'free_delivery_included' => true, 'delivery_time_text' => '٢–٤ أيام عمل',
    ]);
    $checkout = app(CheckoutService::class);

    foreach (['499.99' => '25.00', '500.00' => '25.00', '500.01' => '0.00'] as $price => $fee) {
        $quote = $checkout->quote(dlvSession(dlvProduct(['price' => $price])), 'delivery', 'داخل المدينة');
        expect($quote['shipping_fee'])->toBe($fee)
            ->and($quote['free_delivery'])->toBe($fee === '0.00')
            ->and($quote['delivery_time_text'])->toBe('٢–٤ أيام عمل');
    }

    $order = dlvOrder('500.01', [
        'fulfillment_method' => 'delivery', 'shipping_zone' => 'داخل المدينة',
        'guest_address' => 'عنوان تجريبي',
    ]);
    expect((string) $order->shipping_fee)->toBe('0.00')
        ->and($order->free_delivery_applied)->toBeTrue()
        ->and($order->delivery_zone_id)->not->toBeNull()
        ->and($order->delivery_time_snapshot)->toBe('٢–٤ أيام عمل')
        ->and((string) $order->total)->toBe('500.01');
});

it('free delivery basis is products subtotal before fee and tax, threshold configurable and disableable', function (): void {
    dlvEnableSales([
        'tax_enabled' => true, 'tax_rate_percent' => '15.00', 'prices_include_tax' => false,
    ]);
    DeliveryZone::query()->create([
        'name' => 'مشمولة', 'fee' => '25.00', 'is_active' => true, 'free_delivery_included' => true,
    ]);
    $checkout = app(CheckoutService::class);

    // Subtotal 500.00 + tax 75: still not above the threshold on the
    // documented basis (subtotal before fee/tax), so the fee applies.
    $quote = $checkout->quote(dlvSession(dlvProduct(['price' => '500.00'])), 'delivery', 'مشمولة');
    expect($quote['shipping_fee'])->toBe('25.00')->and($quote['total'])->toBe('600.00');

    // Merchant lowers the threshold: same basket becomes free.
    app(StoreSettings::class)->update(['free_delivery_threshold' => '499.99']);
    $quote = $checkout->quote(dlvSession(dlvProduct(['price' => '500.00'])), 'delivery', 'مشمولة');
    expect($quote['shipping_fee'])->toBe('0.00')->and($quote['free_delivery'])->toBeTrue();

    // Free delivery cannot stay enabled without a valid threshold.
    expect(fn () => app(StoreSettings::class)->update([
        'free_delivery_enabled' => true, 'free_delivery_threshold' => null,
    ]))->toThrow(ValidationException::class);

    // Merchant disables free delivery: fee applies again above threshold.
    app(StoreSettings::class)->update(['free_delivery_enabled' => false]);
    $quote = $checkout->quote(dlvSession(dlvProduct(['price' => '900.00'])), 'delivery', 'مشمولة');
    expect($quote['shipping_fee'])->toBe('25.00')->and($quote['free_delivery'])->toBeFalse();
});

it('zone not included in free delivery pays its fee above the threshold; changing zone re-quotes server-side', function (): void {
    dlvEnableSales();
    DeliveryZone::query()->create(['name' => 'مشمولة', 'fee' => '25.00', 'is_active' => true, 'free_delivery_included' => true]);
    DeliveryZone::query()->create(['name' => 'غير مشمولة', 'fee' => '40.00', 'is_active' => true, 'free_delivery_included' => false]);
    $checkout = app(CheckoutService::class);
    $session = dlvSession(dlvProduct(['price' => '600.00']));

    $included = $checkout->quote($session, 'delivery', 'مشمولة');
    $excluded = $checkout->quote($session, 'delivery', 'غير مشمولة');
    expect($included['shipping_fee'])->toBe('0.00')->and($included['total'])->toBe('600.00')
        ->and($excluded['shipping_fee'])->toBe('40.00')->and($excluded['total'])->toBe('640.00');
});

it('a zone without an approved fee is never offered and never priced zero; pickup stays free', function (): void {
    dlvEnableSales();
    DeliveryZone::query()->create(['name' => 'بلا رسم معتمد', 'fee' => null, 'is_active' => true]);
    DeliveryZone::query()->create(['name' => 'معطلة', 'fee' => '10.00', 'is_active' => false]);
    $checkout = app(CheckoutService::class);
    $product = dlvProduct(['price' => '600.00']);

    expect(app(StoreSettings::class)->shippingZones())->toBe([]);

    $quote = $checkout->quote(dlvSession($product), 'delivery', 'بلا رسم معتمد');
    expect($quote['shipping_available'])->toBeFalse()
        ->and($quote['shipping_fee'])->toBeNull()
        ->and($quote['free_delivery'])->toBeFalse();

    foreach (['بلا رسم معتمد', 'معطلة', 'منطقة مجهولة', null] as $zone) {
        expect(fn () => $checkout->placeOrder(dlvSession($product), dlvPayload([
            'fulfillment_method' => 'delivery', 'shipping_zone' => $zone,
            'guest_address' => 'عنوان تجريبي',
        ]), 'dlv-'.uniqid()))->toThrow(ValidationException::class);
    }
    expect(Order::query()->count())->toBe(0);

    $pickup = $checkout->quote(dlvSession($product), 'pickup', null);
    expect($pickup['shipping_fee'])->toBe('0.00')->and($pickup['shipping_available'])->toBeTrue();
});

it('delivery with no zones and no approved flat fee is rejected, not silently free', function (): void {
    dlvEnableSales(); // delivery on, delivery_fee null, no zones
    $product = dlvProduct();

    $quote = app(CheckoutService::class)->quote(dlvSession($product), 'delivery', null);
    expect($quote['shipping_available'])->toBeFalse()->and($quote['shipping_fee'])->toBeNull();

    expect(fn () => app(CheckoutService::class)->placeOrder(dlvSession($product), dlvPayload([
        'fulfillment_method' => 'delivery', 'guest_address' => 'عنوان تجريبي',
    ]), 'dlv-'.uniqid()))->toThrow(ValidationException::class);
});

it('delivery zones admin is owner/admin only', function (): void {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create(); // staff role
    $zone = DeliveryZone::query()->create(['name' => 'منطقة', 'fee' => '10.00', 'is_active' => true]);

    expect($staff->can('viewAny', DeliveryZone::class))->toBeFalse()
        ->and($staff->can('update', $zone))->toBeFalse()
        ->and($admin->can('viewAny', DeliveryZone::class))->toBeTrue();

    $this->actingAs($admin)->get('/admin/delivery-zones')->assertOk();
    $this->actingAs($staff)->get('/admin/delivery-zones')->assertForbidden();
});

// ---------- Stage 5: delivery failure / refused / warehouse return ----------

function dlvShippedOrder(array $payload = [], array $productAttrs = []): array
{
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00', array_merge([
        'fulfillment_method' => 'delivery', 'guest_address' => 'عنوان تجريبي',
    ], $payload), $productAttrs);
    $orders = app(OrderService::class);
    $orders->confirm($order, $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);

    return [$order->fresh(), $admin];
}

it('failed delivery can be retried and delivered with stock issued exactly once', function (): void {
    dlvEnableSales(['delivery_fee' => '10.00']);
    [$order, $admin] = dlvShippedOrder([], ['stock_quantity' => 5]);
    $orders = app(OrderService::class);
    expect($order->fulfillment_status)->toBe('shipped');

    $orders->markDeliveryFailed($order, $admin, 'العميل غير موجود');
    expect($order->fresh()->fulfillment_status)->toBe('delivery_failed')
        ->and($order->fresh()->delivery_failure_reason)->toBe('العميل غير موجود');

    $orders->retryDelivery($order->fresh(), $admin);
    $orders->deliver($order->fresh(), $admin);
    expect($order->fresh()->fulfillment_status)->toBe('delivered')
        ->and($order->fresh()->status)->toBe('completed')
        ->and(StockMovement::query()->where('order_id', $order->id)->where('type', 'issue')->count())->toBe(1)
        ->and(Product::query()->findOrFail($order->items->first()->product_id)->stock_quantity)->toBe(4);
});

it('refused receipt returns goods to warehouse exactly once, sound restocked and damaged documented', function (): void {
    dlvEnableSales(['delivery_fee' => '10.00']);
    $admin = User::factory()->admin()->create();
    $product = dlvProduct(['stock_quantity' => 5]);
    $order = app(CheckoutService::class)->placeOrder(dlvSession($product, 3), dlvPayload([
        'fulfillment_method' => 'delivery', 'guest_address' => 'عنوان تجريبي',
    ]), 'dlv-'.uniqid())['order'];
    $orders = app(OrderService::class);
    $orders->confirm($order, $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    expect($product->fresh()->stock_quantity)->toBe(2);

    $orders->markRefused($order->fresh(), $admin, 'رفض الاستلام عند الباب');
    $orders->receiveBackToWarehouse($order->fresh(), $admin, [$product->id => 1]);

    $fresh = $order->fresh();
    expect($fresh->fulfillment_status)->toBe('returned_to_warehouse')
        ->and($fresh->status)->toBe('cancelled')
        ->and($fresh->reservation_status)->toBe('returned')
        // 2 sound units restock (2 -> 4); 1 damaged never returns to sellable.
        ->and($product->fresh()->stock_quantity)->toBe(4)
        ->and($product->fresh()->reserved_quantity)->toBe(0)
        ->and(StockMovement::query()->where('order_id', $order->id)->where('type', 'return')->sum('quantity_delta'))->toBe(2)
        ->and(StockMovement::query()->where('order_id', $order->id)->where('type', 'return_damaged')->sum('damaged_quantity'))->toBe(1)
        // Unpaid COD: nothing collected, nothing due after refusal.
        ->and($fresh->remainingMinor())->toBe(0)
        ->and($fresh->payment_status)->toBe('unpaid');

    // Idempotent: a second warehouse receipt is rejected, no double restock.
    expect(fn () => $orders->receiveBackToWarehouse($order->fresh(), $admin))
        ->toThrow(ValidationException::class);
    expect($product->fresh()->stock_quantity)->toBe(4);
});

it('paid order refused at the door moves to refund pending and refunds through the ledger', function (): void {
    dlvEnableSales(['delivery_fee' => '10.00', 'bank_transfer_enabled' => true]);
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00', [
        'fulfillment_method' => 'delivery', 'guest_address' => 'عنوان تجريبي',
        'payment_method' => 'bank_transfer',
    ]);
    $ledger = app(PaymentLedgerService::class);
    $ledger->recordCollection($order, '110.00', 'bank_transfer', 'TRX-1', $admin);
    expect($order->fresh()->payment_status)->toBe('paid');
    $orders0 = app(OrderService::class);
    $orders0->confirm($order->fresh(), $admin);
    $orders0->prepare($order->fresh(), $admin);
    $orders0->dispatch($order->fresh(), $admin);

    $orders = app(OrderService::class);
    $orders->markRefused($order->fresh(), $admin);
    $orders->receiveBackToWarehouse($order->fresh(), $admin);
    expect($order->fresh()->payment_status)->toBe('refund_pending')
        ->and($order->fresh()->netCollectedMinor())->toBe(11000);

    $ledger->recordRefund($order->fresh(), '110.00', 'bank_transfer', 'REF-1', $admin);
    expect($order->fresh()->payment_status)->toBe('refunded')
        ->and($order->fresh()->remainingMinor())->toBe(0);
});

// ---------- Stage 6: collection ledger ----------

it('manual collections reconcile partial, exact and overpaid with actor and reference recorded', function (): void {
    dlvEnableSales(['bank_transfer_enabled' => true]);
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00', ['payment_method' => 'bank_transfer']);
    $ledger = app(PaymentLedgerService::class);

    $record = $ledger->recordCollection($order, '40.00', 'bank_transfer', 'TRX-40', $admin, 'دفعة أولى');
    expect($record->user_id)->toBe($admin->id)
        ->and($record->reference)->toBe('TRX-40')
        ->and($record->recorded_at)->not->toBeNull()
        ->and($order->fresh()->payment_status)->toBe('partially_paid')
        ->and($ledger->summary($order->fresh()))->toMatchArray([
            'collected' => '40.00', 'refunded' => '0.00', 'remaining' => '60.00', 'overpaid' => '0.00',
        ]);

    // Same transfer notice again: rejected, never booked twice.
    expect(fn () => $ledger->recordCollection($order->fresh(), '40.00', 'bank_transfer', 'TRX-40', $admin))
        ->toThrow(ValidationException::class);
    expect(OrderPaymentRecord::query()->where('order_id', $order->id)->count())->toBe(1);

    $ledger->recordCollection($order->fresh(), '70.00', 'bank_transfer', 'TRX-70', $admin);
    $fresh = $order->fresh();
    expect($fresh->payment_status)->toBe('paid')
        ->and($fresh->needs_review)->toBeTrue()
        ->and($ledger->summary($fresh))->toMatchArray(['remaining' => '0.00', 'overpaid' => '10.00']);

    // Refunding the excess settles cleanly back to paid with no review.
    $ledger->recordRefund($fresh, '10.00', 'bank_transfer', 'REF-10', $admin);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->overpaidMinor())->toBe(0);
});

it('refunds never exceed net collected, partial refund on a live order re-opens the balance', function (): void {
    dlvEnableSales();
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00');
    $ledger = app(PaymentLedgerService::class);
    $ledger->recordCollection($order, '100.00', 'cash_on_delivery', null, $admin);
    expect($order->fresh()->payment_status)->toBe('paid');

    expect(fn () => $ledger->recordRefund($order->fresh(), '100.01', 'cash', null, $admin))
        ->toThrow(ValidationException::class);

    $ledger->recordRefund($order->fresh(), '30.00', 'cash', 'REF-30', $admin);
    expect($order->fresh()->payment_status)->toBe('partially_paid')
        ->and($order->fresh()->remainingMinor())->toBe(3000);

    expect(fn () => $ledger->recordRefund($order->fresh(), '30.00', 'cash', 'REF-30', $admin))
        ->toThrow(ValidationException::class);

    // Collecting the reopened balance settles again.
    $ledger->recordCollection($order->fresh(), '30.00', 'cash', null, $admin);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->remainingMinor())->toBe(0);
});

it('markPaidManually books only the remaining balance and markRefunded supports partial amounts', function (): void {
    dlvEnableSales();
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00');
    $ledger = app(PaymentLedgerService::class);
    $ledger->recordCollection($order, '25.00', 'cash_on_delivery', null, $admin);

    app(OrderService::class)->markPaidManually($order->fresh(), $admin);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(OrderPaymentRecord::query()->where('order_id', $order->id)
            ->where('type', 'collection')->sum('amount'))->toBe('100.00');

    app(OrderService::class)->markRefunded($order->fresh(), $admin, partial: true, amount: '40.00');
    expect($order->fresh()->payment_status)->toBe('partially_paid')
        ->and($order->fresh()->remainingMinor())->toBe(4000);
});

it('guest order page shows collected and remaining from the ledger', function (): void {
    dlvEnableSales();
    $admin = User::factory()->admin()->create();
    $product = dlvProduct(['price' => '100.00']);
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1])->assertRedirect();
    $this->post('/checkout', array_merge(dlvPayload(), [
        'idempotency_key' => 'dlv-guest-'.uniqid(),
    ]))->assertRedirect();
    $order = Order::query()->firstOrFail();
    app(PaymentLedgerService::class)->recordCollection($order, '40.00', 'cash_on_delivery', null, $admin);

    $this->get('/orders/'.$order->public_reference)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Orders/Show')
            ->where('order.collectedAmount', '40.00')
            ->where('order.remainingAmount', '60.00'));
});

it('COD and bank transfer cannot be enabled or offered in production without merchant approval', function (): void {
    dlvEnableSales(['bank_transfer_enabled' => true]);
    expect(array_column(app(StoreSettings::class)->paymentMethods(), 'key'))
        ->toContain('cash_on_delivery', 'bank_transfer');

    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(app(StoreSettings::class)->paymentMethods())->toBe([])
            ->and(app(StoreSettings::class)->salesEnabled())->toBeFalse();
        expect(fn () => app(StoreSettings::class)->update(['cod_enabled' => true]))
            ->toThrow(ValidationException::class);
        expect(fn () => app(StoreSettings::class)->update(['bank_transfer_enabled' => true]))
            ->toThrow(ValidationException::class);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('duplicate provider callback books the ledger once; duplicate payment excess is refundable', function (): void {
    dlvEnableSales(['fake_payment_enabled' => true]);
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00', ['payment_method' => 'fake']);
    $payments = app(PaymentService::class);

    $attempt = $payments->initiate($order);
    $payments->handleCallback('fake', $attempt->provider_reference, '100.00', true);
    $payments->handleCallback('fake', $attempt->provider_reference, '100.00', true); // replay
    expect(OrderPaymentRecord::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and($order->fresh()->payment_status)->toBe('paid');

    // A second, distinct payment for the settled order: duplicate, held
    // in the ledger as excess, refundable through the same ledger.
    $second = PaymentAttempt::query()->create([
        'order_id' => $order->id, 'provider' => 'fake', 'method' => 'fake',
        'status' => 'pending', 'amount' => '100.00', 'currency' => 'SAR',
        'provider_reference' => 'fake-dup-'.uniqid(),
    ]);
    $payments->handleCallback('fake', $second->provider_reference, '100.00', true);
    $fresh = $order->fresh();
    expect($second->fresh()->status)->toBe('duplicate')
        ->and($fresh->needs_review)->toBeTrue()
        ->and($fresh->overpaidMinor())->toBe(10000);

    app(PaymentLedgerService::class)->recordRefund($fresh, '100.00', 'bank_transfer', 'REF-DUP', $admin);
    expect($order->fresh()->overpaidMinor())->toBe(0)
        ->and($order->fresh()->payment_status)->toBe('paid');
});

it('callback on an expired attempt changes nothing and books nothing', function (): void {
    dlvEnableSales(['fake_payment_enabled' => true]);
    $order = dlvOrder('100.00', ['payment_method' => 'fake']);
    $payments = app(PaymentService::class);
    $attempt = $payments->initiate($order);
    $attempt->update(['status' => 'expired', 'processed_at' => now()]);

    $processed = $payments->handleCallback('fake', $attempt->provider_reference, '100.00', true);
    expect($processed->status)->toBe('expired')
        ->and(OrderPaymentRecord::query()->where('order_id', $order->id)->count())->toBe(0)
        ->and($order->fresh()->payment_status)->not->toBe('paid');
});

it('late payment after reservation expiry is booked for review and refundable, never revived', function (): void {
    dlvEnableSales(['fake_payment_enabled' => true]);
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00', ['payment_method' => 'fake']);
    $payments = app(PaymentService::class);
    $attempt = $payments->initiate($order);

    $order->update(['reservation_expires_at' => now()->subMinute()]);
    expect(app(OrderService::class)->expireReservation($order->fresh()))->toBeTrue();
    expect($order->fresh()->status)->toBe('expired');

    $payments->handleCallback('fake', $attempt->provider_reference, '100.00', true);
    $fresh = $order->fresh();
    expect($attempt->fresh()->status)->toBe('late')
        ->and($fresh->status)->toBe('expired')
        ->and($fresh->payment_status)->toBe('paid_late_review')
        ->and($fresh->netCollectedMinor())->toBe(10000);

    app(PaymentLedgerService::class)->recordRefund($fresh, '100.00', 'bank_transfer', 'REF-LATE', $admin);
    expect($order->fresh()->payment_status)->toBe('refunded')
        ->and($order->fresh()->netCollectedMinor())->toBe(0);
});

it('accepting a partial late payment re-reserves and leaves the remainder due', function (): void {
    dlvEnableSales(['fake_payment_enabled' => true]);
    $admin = User::factory()->admin()->create();
    $order = dlvOrder('100.00', ['payment_method' => 'fake']);
    $payments = app(PaymentService::class);
    $attempt = $payments->initiate($order, '40.00');

    $order->update(['reservation_expires_at' => now()->subMinute()]);
    app(OrderService::class)->expireReservation($order->fresh());
    $payments->handleCallback('fake', $attempt->provider_reference, '40.00', true);
    expect($order->fresh()->payment_status)->toBe('paid_late_review');

    app(OrderService::class)->acceptLatePayment($order->fresh(), $admin);
    $fresh = $order->fresh();
    expect($fresh->status)->toBe('confirmed')
        ->and($fresh->reservation_status)->toBe('active')
        ->and($fresh->payment_status)->toBe('partially_paid')
        ->and($fresh->remainingMinor())->toBe(6000);
});
