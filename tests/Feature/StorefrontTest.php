<?php

use App\Models\Category;
use App\Models\Product;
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

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('categories', 1)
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
