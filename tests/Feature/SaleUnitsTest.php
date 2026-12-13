<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Models\StockMovement;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function suEnableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales', 'sales_enabled' => true,
        'pickup_enabled' => true, 'cod_enabled' => true,
    ], $extra));
}

/** Product with retail pack (base, factor 1) + wholesale carton (factor 20). */
function suProduct(int $stock = 100, array $attributes = []): array
{
    $product = Product::factory()->create(array_merge([
        'price_type' => 'fixed', 'price' => '6.25', 'unit_label' => 'ربطة',
        'stock_quantity' => $stock, 'stock_tracked' => true,
    ], $attributes));
    $retail = ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'ربطة', 'kind' => 'retail',
        'price' => '6.25', 'conversion_factor' => 1, 'contains_label' => '50 حبة',
        'is_default' => true, 'sort_order' => 1,
    ]);
    $wholesale = ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'كرتون', 'kind' => 'wholesale',
        'price' => '110.00', 'conversion_factor' => 20, 'contains_label' => '20 ربطة',
        'sort_order' => 2,
    ]);

    return [$product->fresh(), $retail, $wholesale];
}

function suSession(): Store
{
    $session = new Store('su-'.uniqid(), new ArraySessionHandler(120));
    $session->start();

    return $session;
}

function suCheckout(Store $session, string $key): array
{
    return app(CheckoutService::class)->placeOrder($session, [
        'guest_name' => 'عميل', 'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup', 'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], $key);
}

it('sells wholesale and retail from one shared base stock with snapshots', function (): void {
    suEnableSales();
    [$product, $retail, $wholesale] = suProduct(100);
    $session = suSession();
    app(CartService::class)->add($session, $product, 2, $wholesale->id);
    app(CartService::class)->add($session, $product, 3, $retail->id);

    $detailed = app(CartService::class)->detailed($session);
    expect($detailed['lines'])->toHaveCount(2)
        ->and($detailed['subtotal'])->toBe('238.75') // 2×110 + 3×6.25
        ->and($detailed['has_issues'])->toBeFalse();

    $result = suCheckout($session, 'su-key-1');
    $order = $result['order'];
    expect($order->subtotal)->toBe('238.75')
        ->and($product->fresh()->reserved_quantity)->toBe(43) // 2×20 + 3×1
        ->and($product->fresh()->stock_quantity)->toBe(100);

    $items = $order->items()->orderBy('id')->get();
    expect($items[0]->sale_unit_name)->toBe('كرتون')
        ->and($items[0]->conversion_factor)->toBe(20)
        ->and($items[0]->base_quantity)->toBe(40)
        ->and($items[0]->unit_price)->toBe('110.00')
        ->and($items[1]->sale_unit_name)->toBe('ربطة')
        ->and($items[1]->base_quantity)->toBe(3);

    // One reservation movement per product, in base units.
    $movements = StockMovement::query()->where('product_id', $product->id)
        ->where('type', 'reserve')->get();
    expect($movements)->toHaveCount(1)
        ->and($movements[0]->reserved_delta)->toBe(43);
});

it('rejects buying the same product in two units beyond shared stock', function (): void {
    suEnableSales();
    [$product, $retail, $wholesale] = suProduct(25);
    $session = suSession();
    // 1 carton (20) + 6 packs (6) = 26 base > 25 available.
    app(CartService::class)->add($session, $product, 1, $wholesale->id);
    app(CartService::class)->add($session, $product, 6, $retail->id);

    expect(app(CartService::class)->detailed($session)['has_issues'])->toBeTrue();
    suCheckout($session, 'su-key-2');
})->throws(ValidationException::class);

it('never sells a unit without approved factor, price, or pending approval', function (): void {
    suEnableSales();
    [$product, $retail] = suProduct(50);
    $noFactor = ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'بالة', 'price' => '200.00',
        'conversion_factor' => null, 'sort_order' => 3,
    ]);
    $noPrice = ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'حزمة', 'price' => null,
        'conversion_factor' => 5, 'sort_order' => 4,
    ]);
    $pending = ProductSaleUnit::query()->create([
        'product_id' => $product->id, 'name' => 'صندوق', 'price' => '90.00',
        'conversion_factor' => 10, 'pending_approval' => true, 'sort_order' => 5,
    ]);

    foreach ([$noFactor, $noPrice, $pending] as $unit) {
        expect($unit->isSellable())->toBeFalse()
            ->and($unit->notSellableReason())->not->toBeNull();
        $session = suSession();
        try {
            app(CartService::class)->add($session, $product->fresh(), 1, $unit->id);
            $this->fail('unit '.$unit->name.' must not enter the cart');
        } catch (ValidationException) {
            expect(app(CartService::class)->raw($session))->toBe([]);
        }
    }

    // A product whose only units are unapproved is not purchasable.
    $only = Product::factory()->create([
        'price_type' => 'inquiry', 'price' => null, 'stock_quantity' => 10,
    ]);
    ProductSaleUnit::query()->create([
        'product_id' => $only->id, 'name' => 'كرتون', 'price' => '100.00',
        'conversion_factor' => null,
    ]);
    expect($only->fresh()->isPurchasable())->toBeFalse();
});

it('keeps legacy single-unit products working unchanged', function (): void {
    suEnableSales();
    $product = Product::factory()->create([
        'price_type' => 'fixed', 'price' => '50.00', 'unit_label' => 'حبة',
        'stock_quantity' => 10,
    ]);
    $session = suSession();
    app(CartService::class)->add($session, $product, 2);
    $result = suCheckout($session, 'su-legacy');
    $item = $result['order']->items()->first();
    expect($item->sale_unit_id)->toBeNull()
        ->and($item->conversion_factor)->toBe(1)
        ->and($item->base_quantity)->toBe(2)
        ->and($product->fresh()->reserved_quantity)->toBe(2);
});

it('dispatch, cancel and partial return move base quantities', function (): void {
    suEnableSales();
    [$product, $retail, $wholesale] = suProduct(100);
    $orders = app(OrderService::class);

    // Order A: 1 carton + 2 packs = 22 base; dispatch issues 22.
    $session = suSession();
    app(CartService::class)->add($session, $product, 1, $wholesale->id);
    app(CartService::class)->add($session, $product, 2, $retail->id);
    $orderA = suCheckout($session, 'su-a')['order'];
    $orders->confirm($orderA);
    $orders->prepare($orderA->fresh());
    $orders->dispatch($orderA->fresh());
    expect($product->fresh()->stock_quantity)->toBe(78)
        ->and($product->fresh()->reserved_quantity)->toBe(0);

    // Partial return: 1 carton sound (20 base back), 1 pack damaged (1).
    $orders->completePickup($orderA->fresh());
    $orders->requestReturn($orderA->fresh(), 'سبب');
    $orders->decideReturn($orderA->fresh(), true);
    $items = $orderA->items()->orderBy('id')->get();
    $orders->receivePartialReturn($orderA->fresh(), [
        $items[0]->id => ['sound' => 1, 'damaged' => 0],
        $items[1]->id => ['sound' => 0, 'damaged' => 1],
    ], 'su-return-1');
    expect($product->fresh()->stock_quantity)->toBe(98); // 78 + 20, damaged not restocked

    // Order B cancelled before dispatch releases the full base reserve.
    $sessionB = suSession();
    app(CartService::class)->add($sessionB, $product->fresh(), 2, $wholesale->id);
    $orderB = suCheckout($sessionB, 'su-b')['order'];
    expect($product->fresh()->reserved_quantity)->toBe(40);
    $orders->cancel($orderB->fresh(), null, 'إلغاء');
    expect($product->fresh()->reserved_quantity)->toBe(0)
        ->and($product->fresh()->stock_quantity)->toBe(98);
});

it('free delivery threshold uses sale-unit totals', function (): void {
    suEnableSales([
        'delivery_enabled' => true,
        'free_delivery_threshold' => '500',
    ]);
    [$product, $retail, $wholesale] = suProduct(200);
    $session = suSession();
    app(CartService::class)->add($session, $product, 5, $wholesale->id); // 550
    $quote = app(CheckoutService::class)->quote($session, 'pickup', null);
    expect($quote['subtotal'])->toBe('550.00');
});

it('cart line can change sale unit and merges with existing line', function (): void {
    suEnableSales();
    [$product, $retail, $wholesale] = suProduct(100);
    $session = suSession();
    $cart = app(CartService::class);
    $cart->add($session, $product, 1, $retail->id);
    $cart->add($session, $product, 1, $wholesale->id);
    $cart->changeUnit($session, $product->id, $retail->id, $wholesale->id);
    $detailed = $cart->detailed($session);
    expect($detailed['lines'])->toHaveCount(1)
        ->and($detailed['lines'][0]['quantity'])->toBe(2)
        ->and($detailed['lines'][0]['unit_label'])->toBe('كرتون')
        ->and($detailed['subtotal'])->toBe('220.00');
});
