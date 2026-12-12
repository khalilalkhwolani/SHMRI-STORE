<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Money;
use Illuminate\Contracts\Session\Session;
use Illuminate\Validation\ValidationException;

/**
 * Simple session cart. Only published products with an approved fixed
 * price may enter; inquiry-priced products never do. Prices/availability
 * are always re-read from the server — the price captured at add time is
 * kept only to disclose changes to the customer before confirmation.
 */
class CartService
{
    private const SESSION_KEY = 'cart.items';

    private const MAX_LINES = 50;

    public function __construct(private readonly StoreSettings $settings) {}

    public function add(Session $session, Product $product, int $quantity = 1): void
    {
        $this->assertPurchasable($product);
        $items = $this->raw($session);
        $current = $items[$product->id]['quantity'] ?? 0;
        $this->assertQuantity($current + $quantity);
        $this->assertProductQuantity($product, $current + $quantity);
        if (! isset($items[$product->id]) && count($items) >= self::MAX_LINES) {
            throw ValidationException::withMessages(['cart' => 'السلة ممتلئة؛ أكمل الطلب الحالي أولًا.']);
        }
        $items[$product->id] = [
            'quantity' => $current + $quantity,
            'price_at_add' => $items[$product->id]['price_at_add'] ?? Money::toDecimal(Money::toMinor((string) $product->price)),
        ];
        $session->put(self::SESSION_KEY, $items);
    }

    public function update(Session $session, int $productId, int $quantity): void
    {
        $items = $this->raw($session);
        if (! isset($items[$productId])) {
            return;
        }
        if ($quantity < 1) {
            unset($items[$productId]);
        } else {
            $this->assertQuantity($quantity);
            $product = Product::query()->find($productId);
            if ($product !== null) {
                $this->assertProductQuantity($product, $quantity);
            }
            $items[$productId]['quantity'] = $quantity;
        }
        $session->put(self::SESSION_KEY, $items);
    }

    public function remove(Session $session, int $productId): void
    {
        $items = $this->raw($session);
        unset($items[$productId]);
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
     * explicit price-change disclosure per line.
     *
     * @return array{lines: list<array<string, mixed>>, subtotal: string, has_issues: bool, has_price_changes: bool}
     */
    public function detailed(Session $session): array
    {
        $items = $this->raw($session);
        if ($items === []) {
            return ['lines' => [], 'subtotal' => '0.00', 'has_issues' => false, 'has_price_changes' => false];
        }

        $products = Product::query()->whereIn('id', array_keys($items))->get()->keyBy('id');
        $lines = [];
        $subtotalMinor = 0;
        $hasIssues = false;
        $hasPriceChanges = false;

        foreach ($items as $productId => $item) {
            $product = $products->get($productId);
            $quantity = (int) $item['quantity'];
            if ($product === null || ! $product->isPurchasable()) {
                $hasIssues = true;
                $lines[] = [
                    'product_id' => (int) $productId,
                    'name' => $product?->name ?? 'منتج لم يعد متاحًا',
                    'sku' => $product?->sku,
                    'unit_label' => $product?->unit_label,
                    'slug' => $product?->slug,
                    'image_url' => $product?->image_url,
                    'quantity' => $quantity,
                    'unit_price' => null,
                    'price_at_add' => $item['price_at_add'] ?? null,
                    'price_changed' => false,
                    'available_quantity' => 0,
                    'line_total' => '0.00',
                    'issue' => 'هذا المنتج لم يعد متاحًا للشراء المباشر.',
                ];

                continue;
            }

            $unitMinor = Money::toMinor((string) $product->price);
            $priceChanged = Money::toMinor($item['price_at_add'] ?? null) !== $unitMinor;
            $available = $product->availableQuantity();
            $issue = $product->quantityIssue($quantity);
            if ($issue !== null) {
                $hasIssues = true;
            } elseif ($quantity > $available) {
                $issue = $available > 0
                    ? 'المتاح حاليًا '.$available.' فقط من هذا المنتج.'
                    : 'هذا المنتج غير متوفر حاليًا.';
                $hasIssues = true;
            }
            $hasPriceChanges = $hasPriceChanges || $priceChanged;
            $lineMinor = $unitMinor * $quantity;
            if ($issue === null) {
                $subtotalMinor += $lineMinor;
            }
            $lines[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit_label' => $product->unit_label,
                'slug' => $product->slug,
                'image_url' => $product->image_url,
                'quantity' => $quantity,
                'unit_price' => Money::toDecimal($unitMinor),
                'price_at_add' => $item['price_at_add'] ?? null,
                'price_changed' => $priceChanged,
                'available_quantity' => $available,
                'min_order_quantity' => $product->min_order_quantity,
                'order_multiple' => $product->order_multiple,
                'line_total' => Money::toDecimal($lineMinor),
                'issue' => $issue,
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
        $products = Product::query()->whereIn('id', array_keys($items))->get()->keyBy('id');
        foreach ($items as $productId => $item) {
            $product = $products->get($productId);
            if ($product !== null && $product->price !== null) {
                $items[$productId]['price_at_add'] = Money::toDecimal(Money::toMinor((string) $product->price));
            }
        }
        $session->put(self::SESSION_KEY, $items);
    }

    /**
     * @return array<int, array{quantity: int, price_at_add: ?string}>
     */
    public function raw(Session $session): array
    {
        $items = $session->get(self::SESSION_KEY, []);

        return is_array($items) ? $items : [];
    }

    private function assertPurchasable(Product $product): void
    {
        if (! $product->isPurchasable()) {
            throw ValidationException::withMessages([
                'product' => 'هذا المنتج غير متاح للشراء المباشر؛ بيانات البيع المعتمدة غير مكتملة (سعر معتمد ووحدة بيع ومخزون معروف).',
            ]);
        }
    }

    private function assertProductQuantity(Product $product, int $quantity): void
    {
        $issue = $product->quantityIssue($quantity);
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
