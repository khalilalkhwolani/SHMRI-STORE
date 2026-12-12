<?php

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function areaEnableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales',
        'sales_enabled' => true,
        'pickup_enabled' => true,
        'delivery_enabled' => true,
        'cod_enabled' => true,
    ], $extra));
}

function areaProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'fixed',
        'price' => '100.00',
        'stock_quantity' => 10,
    ], $attributes));
}

function areaPayload(array $overrides = []): array
{
    return array_merge([
        'guest_name' => 'عميل المؤسسة',
        'guest_phone' => '0501234567',
        'guest_email' => 'guest@example.test',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], $overrides);
}

function areaSession(Product $product, int $quantity = 1): Store
{
    $session = new Store('area-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, $quantity);

    return $session;
}

// ---------- ADR-018: owner-approved delivery areas ----------

it('seed command creates exactly the four approved areas, idempotent, never overwriting merchant edits', function (): void {
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();

    $zones = DeliveryZone::query()->announced()->get();
    expect($zones->pluck('name')->all())->toBe(['الحمدانية', 'الرحيلي', 'أبحر', 'الريان'])
        ->and($zones->every(fn (DeliveryZone $zone): bool => $zone->fee === null
            && $zone->delivery_time_text === null
            && $zone->is_active
            && $zone->free_delivery_included))->toBeTrue();

    // Merchant approves a fee/duration and switches one area off.
    DeliveryZone::query()->where('name', 'الحمدانية')
        ->update(['fee' => '30.00', 'delivery_time_text' => 'يوما عمل', 'free_delivery_included' => false]);
    DeliveryZone::query()->where('name', 'الريان')->update(['is_active' => false]);

    // Re-running creates nothing and preserves every merchant edit.
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();

    expect(DeliveryZone::query()->count())->toBe(4);
    $hamdaniya = DeliveryZone::query()->where('name', 'الحمدانية')->firstOrFail();
    expect((string) $hamdaniya->fee)->toBe('30.00')
        ->and($hamdaniya->delivery_time_text)->toBe('يوما عمل')
        ->and($hamdaniya->free_delivery_included)->toBeFalse()
        ->and(DeliveryZone::query()->where('name', 'الريان')->value('is_active'))->toBeFalse();
});

it('database seeder never seeds delivery areas automatically', function (): void {
    $this->seed();
    expect(DeliveryZone::query()->count())->toBe(0);
});

it('announced areas are listed with fee-pending state; only approved-fee areas are checkoutable', function (): void {
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();
    DeliveryZone::query()->where('name', 'أبحر')->update(['fee' => '45.00']);

    $announced = app(StoreSettings::class)->announcedDeliveryZones();
    expect(array_column($announced, 'name'))->toBe(['الحمدانية', 'الرحيلي', 'أبحر', 'الريان']);

    $byName = collect($announced)->keyBy('name');
    expect($byName['الحمدانية']['fee'])->toBeNull()
        ->and($byName['الحمدانية']['checkout_available'])->toBeFalse()
        ->and($byName['أبحر']['fee'])->toBe('45.00')
        ->and($byName['أبحر']['checkout_available'])->toBeTrue()
        ->and(array_column(app(StoreSettings::class)->shippingZones(), 'name'))->toBe(['أبحر']);
});

it('delivery to an approved area with an approved fee completes with server totals and free delivery above 500', function (): void {
    areaEnableSales(); // free delivery on, strict threshold 500.00
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();
    DeliveryZone::query()->where('name', 'الرحيلي')->update(['fee' => '25.00']);
    $checkout = app(CheckoutService::class);

    // Below/at threshold the approved fee applies; above it is free
    // (the four areas are included in free delivery by default).
    foreach (['500.00' => '25.00', '500.01' => '0.00'] as $price => $fee) {
        $quote = $checkout->quote(areaSession(areaProduct(['price' => $price])), 'delivery', 'الرحيلي');
        expect($quote['shipping_available'])->toBeTrue()
            ->and($quote['shipping_fee'])->toBe($fee)
            ->and($quote['shipping_message'])->toBeNull();
    }

    $order = $checkout->placeOrder(
        areaSession(areaProduct(['price' => '600.00'])),
        areaPayload([
            'fulfillment_method' => 'delivery', 'shipping_zone' => 'الرحيلي',
            'guest_address' => 'حي الرحيلي',
        ]),
        'area-'.uniqid(),
    )['order'];
    expect((string) $order->shipping_fee)->toBe('0.00')
        ->and($order->free_delivery_applied)->toBeTrue()
        ->and($order->shipping_zone)->toBe('الرحيلي')
        ->and((string) $order->total)->toBe('600.00');

    $paid = $checkout->placeOrder(
        areaSession(areaProduct(['price' => '100.00'])),
        areaPayload([
            'fulfillment_method' => 'delivery', 'shipping_zone' => 'الرحيلي',
            'guest_address' => 'حي الرحيلي',
        ]),
        'area-'.uniqid(),
    )['order'];
    expect((string) $paid->shipping_fee)->toBe('25.00')
        ->and((string) $paid->total)->toBe('125.00');
});

it('other area, unknown area and fee-pending area are rejected server-side in quote and checkout; pickup always works', function (): void {
    areaEnableSales();
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();
    DeliveryZone::query()->where('name', 'الحمدانية')->update(['fee' => '30.00']);
    // أبحر stays fee-pending; الريان deactivated by the merchant.
    DeliveryZone::query()->where('name', 'الريان')->update(['is_active' => false, 'fee' => '20.00']);
    $checkout = app(CheckoutService::class);
    $product = areaProduct(['price' => '600.00']);

    $cases = [
        DeliveryZone::OTHER_AREA_VALUE => 'قريباً ستكون متاحة',
        'حي غير مدرج' => 'قريباً ستكون متاحة',
        'الريان' => 'قريباً ستكون متاحة', // inactive = not an announced area
        'أبحر' => 'لم يُعتمد بعد',          // announced, fee pending
        '' => 'اختر منطقة التوصيل',
        null => 'اختر منطقة التوصيل',
    ];
    foreach ($cases as $zone => $messagePart) {
        $quote = $checkout->quote(areaSession($product), 'delivery', $zone);
        expect($quote['shipping_available'])->toBeFalse()
            ->and($quote['shipping_fee'])->toBeNull()
            ->and($quote['free_delivery'])->toBeFalse()
            ->and($quote['shipping_message'])->toContain($messagePart);

        try {
            $checkout->placeOrder(areaSession($product), areaPayload([
                'fulfillment_method' => 'delivery', 'shipping_zone' => $zone,
                'guest_address' => 'عنوان العميل',
            ]), 'area-'.uniqid());
            $this->fail('delivery to a non-approved area must be rejected');
        } catch (ValidationException $exception) {
            expect($exception->validator->errors()->first('shipping_zone'))->toContain($messagePart);
        }
    }
    expect(Order::query()->count())->toBe(0);

    // Pickup is always the alternative, even while fees are pending.
    $pickupQuote = $checkout->quote(areaSession($product), 'pickup', null);
    expect($pickupQuote['shipping_available'])->toBeTrue()
        ->and($pickupQuote['shipping_fee'])->toBe('0.00');
    $pickupOrder = $checkout->placeOrder(
        areaSession($product), areaPayload(), 'area-'.uniqid(),
    )['order'];
    expect($pickupOrder->fulfillment_method)->toBe('pickup')
        ->and((string) $pickupOrder->total)->toBe('600.00');
});

it('tampered zone name is rejected even with an approved flat fee and no zones configured', function (): void {
    areaEnableSales(['delivery_fee' => '10.00']);
    $checkout = app(CheckoutService::class);
    $product = areaProduct();

    foreach ([DeliveryZone::OTHER_AREA_VALUE, 'منطقة مخترعة'] as $zone) {
        $quote = $checkout->quote(areaSession($product), 'delivery', $zone);
        expect($quote['shipping_available'])->toBeFalse()
            ->and($quote['shipping_message'])->toContain('قريباً ستكون متاحة');
        expect(fn () => $checkout->placeOrder(areaSession($product), areaPayload([
            'fulfillment_method' => 'delivery', 'shipping_zone' => $zone,
            'guest_address' => 'عنوان العميل',
        ]), 'area-'.uniqid()))->toThrow(ValidationException::class);
    }
    expect(Order::query()->count())->toBe(0);
});

it('checkout page lists the four announced areas and delivery-areas page derives from active zones', function (): void {
    areaEnableSales();
    $this->artisan('shmri:seed-delivery-zones')->assertSuccessful();
    DeliveryZone::query()->where('name', 'الحمدانية')->update(['fee' => '30.00']);
    DeliveryZone::query()->where('name', 'الريان')->update(['is_active' => false]);

    $product = areaProduct();
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1]);

    $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Checkout/Index')
        ->where('fulfillment.zones.0.name', 'الحمدانية')
        ->where('fulfillment.zones.0.checkout_available', true)
        ->where('fulfillment.zones.1.name', 'الرحيلي')
        ->where('fulfillment.zones.1.fee', null)
        ->where('fulfillment.zones.1.checkout_available', false)
        ->where('fulfillment.zones.2.name', 'أبحر')
        ->has('fulfillment.zones', 3)); // inactive الريان is not announced

    // HTTP quote for the other-area sentinel: unavailable + clear message.
    $this->getJson('/checkout/quote?fulfillment_method=delivery&shipping_zone='.urlencode(DeliveryZone::OTHER_AREA_VALUE))
        ->assertOk()
        ->assertJsonPath('quote.shipping_available', false)
        ->assertJsonPath('quote.shipping_fee', null)
        ->assertJson(fn ($json) => $json->whereType('quote.shipping_message', 'string')->etc());

    $this->get('/delivery-areas')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Content/DeliveryAreas')
        ->has('zones', 3)
        ->where('zones.0.name', 'الحمدانية')
        ->where('zones.0.fee', '30.00')
        ->where('zones.1.fee', null)
        ->where('freeDeliveryThreshold', '500.00'));

    $this->get('/sitemap.xml')->assertOk()->assertSee('/delivery-areas', false);
});

it('throttle counters are per-route: quote hits never 429 checkout', function (): void {
    areaEnableSales();
    $product = areaProduct();
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1]);

    // More quote hits than the checkout limit (10/min): with Laravel's
    // shared unnamed-throttle counter this used to 429 the checkout POST.
    for ($i = 0; $i < 12; $i++) {
        $this->getJson('/checkout/quote?fulfillment_method=pickup')->assertOk();
    }

    $this->post('/checkout', areaPayload(['idempotency_key' => 'area-throttle-'.uniqid()]))
        ->assertRedirect();
    expect(Order::query()->count())->toBe(1);
});
