<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\StorePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders the storefront homepage using database-backed content', function (): void {
    $category = Category::factory()->create(['name' => 'أكواب ورقية']);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'name' => 'كوب ورقي 8 أونصات',
        'is_featured' => true,
    ]);
    $policy = StorePage::query()->create([
        'title' => 'سياسة الخصوصية',
        'slug' => 'privacy-policy',
        'body' => 'نص سياسة الخصوصية التجريبي.',
        'is_published' => true,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('categories', 1)
            ->where('categories.0.products_count', 1)
            ->has('navCategories', 1)
            ->has('policyPages', 1)
            ->where('policyPages.0.slug', $policy->slug)
            ->has('featuredProducts', 1)
            ->where('featuredProducts.0.id', $product->id));
});

it('does not expose draft products in the public catalog', function (): void {
    $published = Product::factory()->create(['name' => 'منتج منشور']);
    Product::factory()->create(['name' => 'منتج مسودة', 'status' => 'draft', 'published_at' => null]);

    $this->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.id', $published->id));
});

it('does not show products assigned to an inactive category', function (): void {
    $category = Category::factory()->create(['is_active' => false]);
    Product::factory()->create(['category_id' => $category->id]);

    $this->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 0));
});

it('renders product detail, category, content, policy, and sitemap routes', function (): void {
    $category = Category::factory()->create(['name' => 'علب تغليف', 'slug' => 'boxes']);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'name' => 'علبة تغليف شفافة',
        'slug' => 'clear-box',
    ]);
    StorePage::query()->create([
        'title' => 'الشروط والأحكام',
        'slug' => 'terms',
        'body' => 'بنود الشروط.',
        'is_published' => true,
    ]);

    $this->get("/products/{$product->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Show')
            ->where('product.id', $product->id));

    $this->get("/categories/{$category->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->where('heading', $category->name)
            ->has('products.data', 1));

    $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Content/About'));
    $this->get('/contact')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Content/Contact'));
    $this->get('/policies/terms')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Content/Policy'));
    $this->get('/sitemap.xml')->assertOk()->assertSee($product->slug);
});
