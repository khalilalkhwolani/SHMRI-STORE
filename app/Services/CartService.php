<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Support\Money;
use Illuminate\Contracts\Session\Session;
use Illuminate\Validation\ValidationException;

/**
 * Simple session cart. Only published products with approved sale data
 * may enter; inquiry-priced products never do. Prices/availability are
 * always re-read from the server — the price captured at add time is
 * kept only to disclose changes to the customer before confirmation.
 *
 * ADR-020: a line is product + sale unit. The same product may appear
 * twice in different sale units (e.g. one carton + two packs); stock is
 * shared in base units, so availability is checked on the aggregated
 * base quantity across lines. Legacy lines (no sale unit) keep working
 * for products without sale units. Session keys are "productId:unitId"
 * (unitId 0 = legacy); pre-ADR-020 numeric keys are read as legacy.
 */
class CartService
{
    private const SESSION_KEY = 'cart.items';

    private const MAX_LINES = 50;

    public function __construct(private readonly StoreSettings $settings) {}

    public static function lineKey(int $productId, ?int $saleUnitId): string
    {
        return $productId.':'.($saleUnitId ?? 0);
    }

    public function add(Session $session, Product $product, int $quantity = 1, ?int $saleUnitId = null): void
    {
        $this->assertPurchasable($product);
        $unit = $this->resolveUnit($product, $saleUnitId);
        $items = $this->raw($session);
        $key = self::lineKey($product->id, $unit?->id);
        $current = $items[$key]['quantity'] ?? 0;
        $this->assertQuantity($current + $quantity);
        $this->assertLineQuantity($product, $unit, $current + $quantity);
        if (! isset($items[$key]) && count($items) >= self::MAX_LINES) {
            throw ValidationException::withMessages(['cart' => 'السلة ممتلئة؛ أكمل الطلب الحالي أولًا.']);
        }
        $priceMinor = $unit !== null
            ? Money::toMinor((string) $unit->price)
            : Money::toMinor((string) $product->price);
        $items[$key] = [
            'product_id' => $product->id,
            'sale_unit_id' => $unit?->id,
            'quantity' => $current + $quantity,
            'price_at_add' => $items[$key]['price_at_add'] ?? Money::toDecimal($priceMinor),
        ];
        $session->put(self::SESSION_KEY, $items);
    }

    public function update(Session $session, int $productId, int $quantity, ?int $saleUnitId = null): void
    {
        $items = $this->raw($session);
        $key = self::lineKey($productId, $saleUnitId);
        if (! isset($items[$key])) {
            return;
        }
        if ($quantity < 1) {
            unset($items[$key]);
        } else {
            $this->assertQuantity($quantity);
            $product = Product::query()->find($productId);
            if ($product !== null) {
                $unit = $saleUnitId !== null
                    ? ProductSaleUnit::query()->where('product_id', $productId)->find($saleUnitId)
                    : null;
                $this->assertLineQuantity($product, $unit, $quantity);
            }
            $items[$key]['quantity'] = $quantity;
        }
        $session->put(self::SESSION_KEY, $items);
    }

    /** Move a line to another sale unit of the same product. */
    public function changeUnit(Session $session, int $productId, ?int $fromUnitId, int $toUnitId): void
    {
        $items = $this->raw($session);
        $fromKey = self::lineKey($productId, $fromUnitId);
        if (! isset($items[$fromKey])) {
            return;
        }
        $product = Product::query()->findOrFail($productId);
        $this->assertPurchasable($product);
        $unit = $this->resolveUnit($product, $toUnitId);
        $quantity = (int) $items[$fromKey]['quantity'];
        $this->assertLineQuantity($product, $unit, $quantity);
        $toKey = self::lineKey($productId, $unit?->id);
        unset($items[$fromKey]);
        $items[$toKey] = [
            'product_id' => $productId,
            'sale_unit_id' => $unit?->id,
            'quantity' => ($items[$toKey]['quantity'] ?? 0) + $quantity,
            'price_at_add' => Money::toDecimal(Money::toMinor((string) $unit->price)),
        ];
        $session->put(self::SESSION_KEY, $items);
    }

    public function remove(Session $session, int $productId, ?int $saleUnitId = null): void
    {
        $items = $this->raw($session);
        unset($items[self::lineKey($productId, $saleUnitId)]);
        $session->put(self::SESSION_KEY, $items);
    }

    public function clear(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    public function count(Session $session): int
    {
        return array_sum(array_column($this->raw($session), 'quantity'));
    }

    /**
     * Server-revalidated cart view: current prices, availability flags and
     * explicit price-change disclosure per line. Availability accounts
     * for the shared base stock across lines of the same product.
     *
     * @return array{lines: list<array<string, mixed>>, subtotal: string, has_issues: bool, has_price_changes: bool}
     */
    public function detailed(Session $session): array
    {
        $items = $this->raw($session);
        if ($items === []) {
            return ['lines' => [], 'subtotal' => '0.00', 'has_issues' => false, 'has_price_changes' => false];
        }

        $productIds = array_unique(array_column($items, 'product_id'));
        $products = Product::query()->whereIn('id', $productIds)->with('saleUnits')->get()->keyBy('id');

        // Aggregated base demand per product (shared stock, ADR-020).
        $baseDemand = [];
        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            $unit = $this->unitFrom($product, $item['sale_unit_id']);
            $factor = $unit !== null && $unit->conversion_factor !== null ? $unit->conversion_factor : 1;
            $baseDemand[$item['product_id']] = ($baseDemand[$item['product_id']] ?? 0)
                + $factor * (int) $item['quantity'];
        }

        $lines = [];
        $subtotalMinor = 0;
        $hasIssues = false;
        $hasPriceChanges = false;

        foreach ($items as $key => $item) {
            $product = $products->get($item['product_id']);
            $quantity = (int) $item['quantity'];
            $unit = $this->unitFrom($product, $item['sale_unit_id']);
            $unitInvalid = $item['sale_unit_id'] !== null && ($unit === null || ! $unit->isSellable());
            $legacyInvalid = $item['sale_unit_id'] === null && $product !== null && $product->hasSaleUnits();

            if ($product === null || ! $product->isPurchasable() || $unitInvalid || $legacyInvalid) {
                $hasIssues = true;
                $lines[] = [
                    'key' => $key,
                    'product_id' => (int) $item['product_id'],
                    'sale_unit_id' => $item['sale_unit_id'],
                    'name' => $product?->name ?? 'منتج لم يعد متاحًا',
                    'sku' => $product?->sku,
                    'unit_label' => $unit?->name ?? $product?->unit_label,
                    'contains_label' => $unit?->contains_label,
                    'slug' => $product?->slug,
                    'image_url' => $product?->image_url,
                    'quantity' => $quantity,
                    'base_quantity' => $quantity,
                    'unit_price' => null,
                    'price_at_add' => $item['price_at_add'] ?? null,
                    'price_changed' => false,
                    'available_quantity' => 0,
                    'line_total' => '0.00',
                    'issue' => $unitInvalid && $unit !== null
                        ? $unit->notSellableReason()
                        : 'هذا المنتج لم يعد متاحًا للشراء المباشر.',
                    'sale_units' => $this->saleUnitOptions($product),
                ];

                continue;
            }

            $unitMinor = $unit !== null
                ? Money::toMinor((string) $unit->price)
                : Money::toMinor((string) $product->price);
            $factor = $unit !== null ? (int) $unit->conversion_factor : 1;
            $priceChanged = Money::toMinor($item['price_at_add'] ?? null) !== $unitMinor;
            $availableBase = $product->availableQuantity();
            $availableUnits = intdiv($availableBase, $factor);
            $issue = $unit !== null
                ? $unit->quantityIssue($quantity, $product->name)
                : $product->quantityIssue($quantity);
            if ($issue !== null) {
                $hasIssues = true;
            } elseif (($baseDemand[$product->id] ?? 0) > $availableBase) {
                $issue = $availableBase > 0
                    ? 'المتاح حاليًا '.$availableUnits.' '.$this->unitName($product, $unit).' فقط من هذا المنتج.'
                    : 'هذا المنتج غير متوفر حاليًا.';
                $hasIssues = true;
            }
            $hasPriceChanges = $hasPriceChanges || $priceChanged;
            $lineMinor = $unitMinor * $quantity;
            if ($issue === null) {
                $subtotalMinor += $lineMinor;
            }
            $lines[] = [
                'key' => $key,
                'product_id' => $product->id,
                'sale_unit_id' => $unit?->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit_label' => $this->unitName($product, $unit),
                'contains_label' => $unit?->contains_label,
                'conversion_factor' => $factor,
                'slug' => $product->slug,
                'image_url' => $product->image_url,
                'quantity' => $quantity,
                'base_quantity' => $factor * $quantity,
                'unit_price' => Money::toDecimal($unitMinor),
                'price_at_add' => $item['price_at_add'] ?? null,
                'price_changed' => $priceChanged,
                'available_quantity' => $availableUnits,
                'min_order_quantity' => $unit?->min_order_quantity ?? $product->min_order_quantity,
                'order_multiple' => $unit?->order_multiple ?? $product->order_multiple,
                'line_total' => Money::toDecimal($lineMinor),
                'issue' => $issue,
                'sale_units' => $this->saleUnitOptions($product),
            ];
        }

        return [
            'lines' => $lines,
            'subtotal' => Money::toDecimal($subtotalMinor),
            'has_issues' => $hasIssues,
            'has_price_changes' => $hasPriceChanges,
        ];
    }

    /** After the customer explicitly accepts current prices. */
    public function acceptCurrentPrices(Session $session): void
    {
        $items = $this->raw($session);
        $products = Product::query()
            ->whereIn('id', array_unique(array_column($items, 'product_id')))
            ->with('saleUnits')->get()->keyBy('id');
        foreach ($items as $key => $item) {
            $product = $products->get($item['product_id']);
            $unit = $this->unitFrom($product, $item['sale_unit_id']);
            $price = $unit !== null ? $unit->price : $product?->price;
            if ($price !== null) {
                $items[$key]['price_at_add'] = Money::toDecimal(Money::toMinor((string) $price));
            }
        }
        $session->put(self::SESSION_KEY, $items);
    }

    /**
     * Normalized lines keyed "productId:unitId". Legacy numeric keys
     * (pre-ADR-020 sessions) become legacy lines of that product.
     *
     * @return array<string, array{product_id: int, sale_unit_id: ?int, quantity: int, price_at_add: ?string}>
     */
    public function raw(Session $session): array
    {
        $items = $session->get(self::SESSION_KEY, []);
        if (! is_array($items)) {
            return [];
        }
        $normalized = [];
        foreach ($items as $key => $item) {
            if (! is_array($item) || ! isset($item['quantity'])) {
                continue;
            }
            $productId = (int) ($item['product_id'] ?? (is_numeric($key) ? $key : 0));
            if ($productId < 1) {
                continue;
            }
            $saleUnitId = isset($item['sale_unit_id']) && $item['sale_unit_id'] !== null
                ? (int) $item['sale_unit_id'] : null;
            $normalized[self::lineKey($productId, $saleUnitId)] = [
                'product_id' => $productId,
                'sale_unit_id' => $saleUnitId,
                'quantity' => (int) $item['quantity'],
                'price_at_add' => $item['price_at_add'] ?? null,
            ];
        }

        return $normalized;
    }

    /**
     * The unit a line buys through: the requested one (must belong to the
     * product and be sellable), or — when the product has sale units and
     * none was requested — its default sellable unit. Null = legacy
     * single-unit product.
     */
    private function resolveUnit(Product $product, ?int $saleUnitId): ?ProductSaleUnit
    {
        if ($saleUnitId !== null) {
            $unit = ProductSaleUnit::query()
                ->where('product_id', $product->id)->find($saleUnitId);
            if ($unit === null || ! $unit->isSellable()) {
                throw ValidationException::withMessages([
                    'sale_unit_id' => $unit?->notSellableReason()
                        ?? 'وحدة البيع المختارة غير متاحة لهذا المنتج.',
                ]);
            }

            return $unit;
        }

        if (! $product->hasSaleUnits()) {
            return null;
        }

        $sellable = $product->sellableSaleUnits();
        $default = $sellable->firstWhere('is_default', true)
            ?? $sellable->firstWhere('conversion_factor', 1)
            ?? $sellable->first();
        if ($default === null) {
            throw ValidationException::withMessages([
                'sale_unit_id' => 'لا توجد وحدة بيع معتمدة لهذا المنتج حاليًا.',
            ]);
        }

        return $default;
    }

    private function unitFrom(?Product $product, ?int $saleUnitId): ?ProductSaleUnit
    {
        if ($product === null || $saleUnitId === null) {
            return null;
        }
        $units = $product->relationLoaded('saleUnits') ? $product->saleUnits : $product->saleUnits()->get();

        return $units->firstWhere('id', $saleUnitId);
    }

    /** @return list<array{id: int, name: string, price: ?string, contains_label: ?string}> */
    private function saleUnitOptions(?Product $product): array
    {
        if ($product === null || ! $product->hasSaleUnits()) {
            return [];
        }

        return $product->sellableSaleUnits()->map(fn (ProductSaleUnit $unit): array => [
            'id' => $unit->id,
            'name' => $unit->name,
            'price' => $unit->price !== null ? Money::toDecimal(Money::toMinor((string) $unit->price)) : null,
            'contains_label' => $unit->contains_label,
        ])->values()->all();
    }

    private function unitName(Product $product, ?ProductSaleUnit $unit): string
    {
        return $unit?->name ?? (string) $product->unit_label;
    }

    private function assertPurchasable(Product $product): void
    {
        if (! $product->isPurchasable()) {
            throw ValidationException::withMessages([
                'product' => 'هذا المنتج غير متاح للشراء المباشر؛ بيانات البيع المعتمدة غير مكتملة (سعر معتمد ووحدة بيع ومخزون معروف).',
            ]);
        }
    }

    private function assertLineQuantity(Product $product, ?ProductSaleUnit $unit, int $quantity): void
    {
        $issue = $unit !== null
            ? $unit->quantityIssue($quantity, $product->name)
            : $product->quantityIssue($quantity);
        if ($issue !== null) {
            throw ValidationException::withMessages(['quantity' => $issue]);
        }
    }

    private function assertQuantity(int $quantity): void
    {
        $max = max(1, (int) $this->settings->get('cart_max_quantity', 999));
        if ($quantity < 1 || $quantity > $max) {
            throw ValidationException::withMessages([
                'quantity' => 'الكمية يجب أن تكون بين 1 و'.$max.'.',
            ]);
        }
    }
}
