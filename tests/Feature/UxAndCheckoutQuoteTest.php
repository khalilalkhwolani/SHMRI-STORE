<?php

use App\Models\Banner;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\StorePage;
use App\Models\User;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function uxEnableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales',
        'sales_enabled' => true,
        'pickup_enabled' => true,
        'cod_enabled' => true,
    ], $extra));
}

function uxProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'fixed',
        'price' => '100.00',
        'stock_quantity' => 10,
    ], $attributes));
}

function uxCheckoutPayload(array $overrides = []): array
{
    return array_merge([
        'guest_name' => 'عميل المؤسسة',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
        'idempotency_key' => 'ux-key-'.uniqid(),
    ], $overrides);
}

// ---------- Phase 3: managed hero / offers strip / page order ----------

it('home shows the managed hero banner and ordered offers strip, never presentation banners', function (): void {
    Banner::query()->create(['title' => 'بنر رئيسي معطل', 'placement' => 'hero', 'is_active' => false, 'sort_order' => 0]);
    Banner::query()->create(['title' => 'عرض ثانٍ', 'placement' => 'strip', 'is_active' => true, 'sort_order' => 2]);
    Banner::query()->create(['title' => 'مستلزمات أعمالك، في مكان واحد', 'subtitle' => 'توريد وتوزيع', 'placement' => 'hero', 'is_active' => true, 'sort_order' => 1, 'button_label' => 'تصفح المنتجات', 'link_url' => '/products']);
    Banner::query()->create(['title' => 'عرض أول', 'placement' => 'strip', 'is_active' => true, 'sort_order' => 1]);
    Banner::query()->create(['title' => 'بنر عرض', 'placement' => 'hero', 'is_active' => true, 'sort_order' => 0, 'is_presentation' => true]);
    Banner::query()->create(['title' => 'شريط عرض', 'placement' => 'strip', 'is_active' => true, 'sort_order' => 0, 'is_presentation' => true]);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Home')
        ->where('heroBanner.title', 'مستلزمات أعمالك، في مكان واحد')
        ->where('heroBanner.button_label', 'تصفح المنتجات')
        ->has('banners', 2)
        ->where('banners.0.title', 'عرض أول')
        ->where('banners.1.title', 'عرض ثانٍ'));
});

it('home falls back to no hero banner when none is active', function (): void {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('heroBanner', null)
        ->where('banners', []));
});

it('admin content queries and policies exclude presentation banners and pages', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $merchantBanner = Banner::query()->create(['title' => 'بنر المؤسسة', 'placement' => 'strip', 'is_active' => true]);
    $presentationBanner = Banner::query()->create(['title' => 'بنر عرض', 'placement' => 'strip', 'is_active' => true, 'is_presentation' => true]);
    $merchantPage = StorePage::query()->create(['title' => 'سياسة الاستبدال', 'slug' => 'returns', 'body' => 'نص', 'is_published' => true]);
    $presentationPage = StorePage::query()->create(['title' => 'صفحة عرض', 'slug' => 'pres-page', 'body' => 'نص', 'is_published' => true, 'is_presentation' => true]);

    expect(Banner::query()->merchant()->pluck('id')->all())->toBe([$merchantBanner->id])
        ->and(StorePage::query()->merchant()->pluck('id')->all())->toBe([$merchantPage->id])
        ->and($admin->can('update', $merchantBanner))->toBeTrue()
        ->and($admin->can('update', $presentationBanner))->toBeFalse()
        ->and($admin->can('delete', $presentationBanner))->toBeFalse()
        ->and($admin->can('update', $presentationPage))->toBeFalse();
});

it('published policy pages are shared in admin-defined order', function (): void {
    StorePage::query()->create(['title' => 'ب', 'slug' => 'b-page', 'body' => 'نص', 'is_published' => true, 'sort_order' => 2]);
    StorePage::query()->create(['title' => 'أ', 'slug' => 'a-page', 'body' => 'نص', 'is_published' => true, 'sort_order' => 1]);
    StorePage::query()->create(['title' => 'عرض', 'slug' => 'pres', 'body' => 'نص', 'is_published' => true, 'sort_order' => 0, 'is_presentation' => true]);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('policyPages', 2)
        ->where('policyPages.0.slug', 'a-page')
        ->where('policyPages.1.slug', 'b-page'));
});

// ---------- Phase 4: server quote + confirmation safety ----------

it('checkout quote endpoint returns server totals for pickup and delivery with tax', function (): void {
    uxEnableSales([
        'delivery_enabled' => true,
        'tax_enabled' => true,
        'tax_rate_percent' => '15',
        'prices_include_tax' => false,
    ]);
    DeliveryZone::query()->create(['name' => 'داخل المدينة', 'fee' => '15.00', 'is_active' => true]);
    $product = uxProduct();
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 2])->assertRedirect();

    $this->getJson('/checkout/quote?fulfillment_method=pickup')
        ->assertOk()
        ->assertJsonPath('quote.subtotal', '200.00')
        ->assertJsonPath('quote.shipping_fee', '0.00')
        ->assertJsonPath('quote.tax_amount', '30.00')
        ->assertJsonPath('quote.total', '230.00');

    $this->getJson('/checkout/quote?fulfillment_method=delivery&shipping_zone='.urlencode('داخل المدينة'))
        ->assertOk()
        ->assertJsonPath('quote.shipping_fee', '15.00')
        ->assertJsonPath('quote.total', '245.00')
        ->assertJsonPath('cart.subtotal', '200.00');

    $this->getJson('/checkout/quote?fulfillment_method=teleport')->assertUnprocessable();
});

it('checkout quote endpoint is closed while sales are disabled', function (): void {
    $this->getJson('/checkout/quote?fulfillment_method=pickup')->assertNotFound();
});

it('price change between cart and confirmation is disclosed over HTTP before any order', function (): void {
    uxEnableSales();
    $product = uxProduct();
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1])->assertRedirect();
    $product->update(['price' => '120.00']);

    $payload = uxCheckoutPayload();
    $this->post('/checkout', $payload)->assertSessionHasErrors('price_change');
    expect(Order::query()->count())->toBe(0);

    $this->post('/checkout', array_merge($payload, ['price_change_acknowledged' => true]))
        ->assertRedirect();
    expect(Order::query()->sole()->total)->toBe('120.00');
});

it('stock running out before confirmation rejects the order without reservation', function (): void {
    uxEnableSales();
    $product = uxProduct(['stock_quantity' => 5]);
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 3])->assertRedirect();
    $product->update(['stock_quantity' => 2]);

    $this->post('/checkout', uxCheckoutPayload())->assertSessionHasErrors();
    expect(Order::query()->count())->toBe(0)
        ->and($product->fresh()->reserved_quantity)->toBe(0);
});

it('retrying confirmation after a lost response returns the original order once', function (): void {
    uxEnableSales();
    $product = uxProduct();
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 2])->assertRedirect();

    // Same session + same idempotency key + same payload, as a browser
    // retry after a network failure would send. The cart is already
    // cleared by the first success.
    $payload = uxCheckoutPayload(['idempotency_key' => 'ux-retry-key-123456']);
    $first = $this->post('/checkout', $payload);
    $first->assertRedirect();
    // A real browser resends the session cookie on retry; the test client
    // does not persist it automatically, so pass it explicitly.
    $sessionCookie = collect($first->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
    $second = $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->post('/checkout', $payload);
    $second->assertRedirect();

    expect(Order::query()->count())->toBe(1)
        ->and($product->fresh()->reserved_quantity)->toBe(2)
        ->and($second->headers->get('Location'))->toBe($first->headers->get('Location'));
});

it('e2e seed command is guarded to throwaway databases and seeds a purchasable PIM product', function (): void {
    // Refuses a merchant-shaped database name.
    DB::connection()->setDatabaseName('shmri_store');
    try {
        $this->artisan('shmri:e2e-seed')->assertFailed();
    } finally {
        DB::connection()->setDatabaseName('shmri_test');
    }
    expect(Product::query()->where('slug', 'e2e-fixed-price')->exists())->toBeFalse();

    $this->artisan('shmri:e2e-seed')->assertSuccessful();
    $product = Product::query()->where('slug', 'e2e-fixed-price')->sole();
    expect($product->isPurchasable())->toBeTrue()
        ->and($product->min_order_quantity)->toBe(2)
        ->and($product->order_multiple)->toBe(2)
        ->and($product->stock_tracked)->toBeTrue()
        ->and(app(StoreSettings::class)->salesEnabled())->toBeTrue();

    // Idempotent: a second run does not duplicate the fixture.
    $this->artisan('shmri:e2e-seed')->assertSuccessful();
    expect(Product::query()->where('slug', 'e2e-fixed-price')->count())->toBe(1);
});
