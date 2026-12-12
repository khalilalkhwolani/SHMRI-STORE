<?php

use App\Models\Order;
use App\Models\Product;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows cart and order tracking in inquiry mode instead of hiding them', function (): void {
    // Default mode is inquiry: sales are off, but cart/track stay visible.
    expect(app(StoreSettings::class)->salesEnabled())->toBeFalse();

    $this->get('/cart')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Cart/Index')
            ->where('salesEnabled', false)
            ->where('store.salesEnabled', false)
            ->where('store.demoCommerce', false));

    $this->get('/orders/track')->assertOk();

    // Adding to cart in inquiry mode explains itself instead of 404.
    $product = Product::factory()->create(['price_type' => 'inquiry', 'price' => null]);
    $this->post('/cart', ['product_id' => $product->id])
        ->assertRedirect()
        ->assertSessionHas('error');
});

it('demo commerce command enables a full labelled purchase path and --off restores inquiry', function (): void {
    $product = Product::factory()->create([
        'price_type' => 'inquiry',
        'price' => null,
        'stock_quantity' => 0,
    ]);

    $this->artisan('shmri:demo-commerce')->assertSuccessful();

    $settings = app(StoreSettings::class);
    expect($settings->demoCommerceEnabled())->toBeTrue()
        ->and($settings->salesEnabled())->toBeTrue()
        ->and($settings->paymentMethods())->toContain([
            'key' => 'fake',
            'label' => 'دفع تجريبي (معاينة)',
            'instructions' => 'وضع تجربة للمالك: لا يُحصَّل أي مبلغ حقيقي.',
        ]);

    $product->refresh();
    expect($product->price_type)->toBe('fixed')
        ->and($product->price)->not->toBeNull()
        ->and($product->availableQuantity())->toBeGreaterThanOrEqual(50)
        ->and($product->specifications['demo_price'] ?? null)->toBeTrue();

    // Full path: cart -> checkout (fake payment visible) -> order -> paid.
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1])->assertRedirect();

    $this->get('/checkout')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Checkout/Index')
            ->where('store.demoCommerce', true)
            ->where('paymentMethods.0.key', 'fake')
            ->where('paymentMethods.0.label', 'دفع تجريبي (معاينة)'));

    $response = $this->post('/checkout', [
        'guest_name' => 'مالك تجريبي',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'fake',
        'policy_accepted' => true,
        'idempotency_key' => 'demo-commerce-test-'.uniqid(),
    ]);
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/payments/fake/');

    $order = Order::query()->latest('id')->firstOrFail();
    $attempt = $order->paymentAttempts()->latest('id')->firstOrFail();

    $this->post('/payments/fake/'.$attempt->provider_reference.'/callback', ['result' => 'success'])
        ->assertRedirect(route('orders.show', $order->public_reference));

    expect($order->fresh()->payment_status)->toBe('paid');

    // --off: back to inquiry, demo price reverted, order preserved.
    $this->artisan('shmri:demo-commerce', ['--off' => true])->assertSuccessful();

    $settings = app(StoreSettings::class);
    expect($settings->demoCommerceEnabled())->toBeFalse()
        ->and($settings->salesEnabled())->toBeFalse()
        ->and($settings->mode())->toBe('inquiry');

    $product->refresh();
    expect($product->price_type)->toBe('inquiry')
        ->and($product->price)->toBeNull()
        ->and(Order::query()->whereKey($order->id)->exists())->toBeTrue();

    $this->get('/cart')->assertOk();
    $this->get('/orders/track')->assertOk();
});

it('demo commerce is hard-blocked in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->artisan('shmri:demo-commerce')->assertFailed();
        expect(app(StoreSettings::class)->demoCommerceEnabled())->toBeFalse()
            ->and(app(StoreSettings::class)->salesEnabled())->toBeFalse();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});
