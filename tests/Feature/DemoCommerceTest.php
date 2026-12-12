<?php

use App\Models\Order;
use App\Models\Product;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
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
        );

    $this->get('/orders/track')->assertOk();

    // Adding to cart in inquiry mode explains itself instead of 404.
    $product = Product::factory()->create(['price_type' => 'inquiry', 'price' => null]);
    $this->post('/cart', ['product_id' => $product->id])
        ->assertRedirect()
        ->assertSessionHas('error');
});

it('presentation command enables a complete store on isolated copies and --off restores merchant settings', function (): void {
    $product = Product::factory()->create([
        'price_type' => 'inquiry',
        'price' => null,
        'stock_quantity' => 0,
    ]);

    $this->artisan('shmri:presentation')->assertSuccessful();

    $settings = app(StoreSettings::class);
    $methods = collect($settings->paymentMethods());
    expect($settings->salesEnabled())->toBeTrue()
        ->and($methods->pluck('key')->all())->toBe(['cash_on_delivery', 'bank_transfer'])
        ->and($methods->pluck('label')->all())->toBe(['الدفع عند الاستلام', 'تحويل بنكي'])
        ->and($methods->firstWhere('key', 'bank_transfer')['instructions'])->not->toBeEmpty();

    // Merchant row is never written by presentation.
    $product->refresh();
    expect($product->price_type)->toBe('inquiry')
        ->and($product->price)->toBeNull()
        ->and($product->stock_quantity)->toBe(0);

    // The storefront sells the isolated presentation copy instead.
    $copy = Product::query()->presentation()->where('presentation_source_id', $product->id)->firstOrFail();
    expect($copy->price_type)->toBe('fixed')
        ->and($copy->price)->not->toBeNull()
        ->and($copy->availableQuantity())->toBeGreaterThanOrEqual(50)
        ->and(Product::query()->published()->pluck('id')->all())->toBe([$copy->id]);

    // Full path: cart -> checkout (manual methods) -> COD order.
    $this->post('/cart', ['product_id' => $copy->id, 'quantity' => 1])->assertRedirect();

    $this->get('/checkout')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Checkout/Index')
            ->where('paymentMethods.0.key', 'cash_on_delivery')
            ->where('paymentMethods.0.label', 'الدفع عند الاستلام')
            ->where('paymentMethods.1.key', 'bank_transfer')
            ->where('paymentMethods.1.label', 'تحويل بنكي'));

    $response = $this->post('/checkout', [
        'guest_name' => 'عميل المؤسسة',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
        'idempotency_key' => 'presentation-cod-'.uniqid(),
    ]);
    $response->assertRedirect();

    $order = Order::query()->latest('id')->firstOrFail();
    expect($order->is_presentation)->toBeTrue()
        ->and($order->payment_status)->toBe('unpaid')
        ->and($order->paymentLabel())->toBe('الدفع عند الاستلام')
        ->and($order->paymentMethodLabel())->toBe('الدفع عند الاستلام');

    // Bank transfer order waits for the transfer, never claims collection.
    $this->post('/cart', ['product_id' => $copy->id, 'quantity' => 1])->assertRedirect();
    $this->post('/checkout', [
        'guest_name' => 'عميل المؤسسة',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'bank_transfer',
        'policy_accepted' => true,
        'idempotency_key' => 'presentation-bank-'.uniqid(),
    ])->assertRedirect();

    $bankOrder = Order::query()->latest('id')->firstOrFail();
    expect($bankOrder->payment_status)->toBe('unpaid')
        ->and($bankOrder->paymentLabel())->toBe('بانتظار التحويل')
        ->and($bankOrder->paymentMethodLabel())->toBe('تحويل بنكي');

    // --off: merchant settings restored, copies hidden, orders preserved,
    // merchant product still exactly as it was.
    $this->artisan('shmri:presentation', ['--off' => true])->assertSuccessful();

    $settings = app(StoreSettings::class);
    expect($settings->salesEnabled())->toBeFalse()
        ->and($settings->mode())->toBe('inquiry')
        ->and($settings->paymentMethods())->toBe([]);

    $product->refresh();
    expect($product->price_type)->toBe('inquiry')
        ->and($product->price)->toBeNull()
        ->and($product->stock_quantity)->toBe(0)
        ->and($product->reserved_quantity)->toBe(0)
        ->and(Product::query()->published()->pluck('id')->all())->toBe([$product->id])
        ->and(Order::query()->whereKey($order->id)->exists())->toBeTrue()
        ->and(Order::query()->merchant()->count())->toBe(0);

    $this->get('/cart')->assertOk();
    $this->get('/orders/track')->assertOk();
});

it('presentation mode is hard-blocked in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->artisan('shmri:presentation')->assertFailed();
        expect(app(StoreSettings::class)->salesEnabled())->toBeFalse();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('user-visible storefront, admin and order document contain no demo wording', function (): void {
    $paths = [
        resource_path('js'),
        resource_path('views'),
        app_path('Filament'),
        app_path('Http/Controllers'),
    ];

    foreach ($paths as $path) {
        foreach (File::allFiles($path) as $file) {
            $contents = $file->getContents();
            foreach (['تجريبي', 'تجربة', 'معاينة'] as $word) {
                expect(str_contains($contents, $word))->toBeFalse(
                    "كلمة «{$word}» ظاهرة في {$file->getPathname()}"
                );
            }
        }
    }
});
