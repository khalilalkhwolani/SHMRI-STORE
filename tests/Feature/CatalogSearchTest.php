<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StorePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('searches by name and sku and escapes like wildcards', function (): void {
    Product::factory()->create(['name' => 'كوب ورقي أحمر', 'sku' => 'CUP-RED-1']);
    Product::factory()->create(['name' => 'علبة بيتزا', 'sku' => 'BOX-100%']);

    $this->get('/products?q=CUP-RED')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)
            ->where('products.data.0.sku', 'CUP-RED-1'));

    // A literal % must not act as a wildcard matching everything.
    $this->get('/products?q='.urlencode('100%'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)
            ->where('products.data.0.sku', 'BOX-100%'));

    $this->get('/products?q='.urlencode('%'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));
});

it('filters by category, price type, availability and featured', function (): void {
    $cups = Category::factory()->create(['slug' => 'cups']);
    $boxes = Category::factory()->create(['slug' => 'boxes']);
    Product::factory()->create(['category_id' => $cups->id, 'price_type' => 'fixed', 'price' => '5.00', 'stock_quantity' => 3, 'is_featured' => true]);
    Product::factory()->create(['category_id' => $cups->id, 'price_type' => 'inquiry', 'stock_quantity' => 0]);
    Product::factory()->create(['category_id' => $boxes->id, 'price_type' => 'fixed', 'price' => '9.00', 'stock_quantity' => 2]);

    $this->get('/products?category=cups&price_type=fixed&availability=in_stock&featured=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)
            ->where('filters.price_type', 'fixed')
            ->where('filters.availability', 'in_stock'));

    $this->get('/products?availability=out_of_stock')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)
            ->where('products.data.0.price_type', 'inquiry'));
});

it('sorts by price with inquiry products last and paginates server-side', function (): void {
    Product::factory()->create(['name' => 'غالي', 'price_type' => 'fixed', 'price' => '30.00']);
    Product::factory()->create(['name' => 'رخيص', 'price_type' => 'fixed', 'price' => '10.00']);
    Product::factory()->create(['name' => 'استفسار', 'price_type' => 'inquiry', 'price' => null]);
    Product::factory()->count(10)->create();

    $this->get('/products?sort=price_asc&per_page=24')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.name', 'رخيص')
            ->where('products.data.1.name', 'غالي')
            ->where('products.per_page', 24)
            ->where('products.total', 13));

    $this->get('/products?per_page=12&page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)
            ->where('products.current_page', 2));
});

it('rejects invalid filter values', function (): void {
    $this->get('/products?sort=drop-table')->assertSessionHasErrors('sort');
    $this->get('/products?per_page=999')->assertSessionHasErrors('per_page');
    $this->get('/products?price_type=free')->assertSessionHasErrors('price_type');
});

it('exposes the ordered gallery on the product page and hides drafts', function (): void {
    $product = Product::factory()->create(['slug' => 'gallery-product', 'image_path' => 'products/main.jpg']);
    ProductImage::factory()->create(['product_id' => $product->id, 'image_path' => 'products/gallery/b.jpg', 'sort_order' => 2]);
    ProductImage::factory()->create(['product_id' => $product->id, 'image_path' => 'products/gallery/a.jpg', 'sort_order' => 1]);
    Product::factory()->create(['slug' => 'draft-product', 'status' => 'draft', 'published_at' => null]);

    $this->get('/products/gallery-product')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Products/Show')
            ->has('product.images', 2)
            ->where('product.images.0.image_path', 'products/gallery/a.jpg')
            ->where('product.images.1.image_path', 'products/gallery/b.jpg')
            ->where('product.image_url', fn ($url) => str_contains((string) $url, 'products/main.jpg')));

    $this->get('/products/draft-product')->assertNotFound();
});

it('includes categories and published pages in the sitemap only', function (): void {
    $category = Category::factory()->create(['slug' => 'active-cat']);
    Category::factory()->create(['slug' => 'inactive-cat', 'is_active' => false]);
    Product::factory()->create(['category_id' => $category->id, 'slug' => 'visible-product']);
    Product::factory()->create(['slug' => 'hidden-draft', 'status' => 'draft', 'published_at' => null]);
    StorePage::query()->create(['title' => 'الخصوصية', 'slug' => 'privacy', 'body' => 'نص', 'is_published' => true]);
    StorePage::query()->create(['title' => 'مسودة', 'slug' => 'draft-page', 'body' => 'نص', 'is_published' => false]);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('/categories/active-cat')
        ->assertSee('/products/visible-product')
        ->assertSee('/policies/privacy')
        ->assertDontSee('inactive-cat')
        ->assertDontSee('hidden-draft')
        ->assertDontSee('draft-page');
});

it('sends security headers and default seo meta', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'")
        ->assertSee('og:site_name', false)
        ->assertSee('dir="rtl"', false);
});
