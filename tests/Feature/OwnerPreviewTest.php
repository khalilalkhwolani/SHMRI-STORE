<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function makePreviewDraftFixture(): array
{
    $category = Category::query()->create([
        'name' => 'أكواب اختبارية للمعاينة',
        'slug' => 'preview-cups',
        'sort_order' => 1,
        'is_active' => false,
    ]);

    $product = Product::query()->create([
        'category_id' => $category->id,
        'sku' => 'PRV-TEST-01',
        'name' => 'كوب ورقي مسودة للمعاينة',
        'slug' => 'preview-draft-cup',
        'unit_label' => 'كرتون',
        'price_type' => 'inquiry',
        'price' => null,
        'stock_quantity' => 0,
        'image_path' => 'products/initial/shmri-pc-07.jpg',
        'status' => 'draft',
    ]);

    return [$category, $product];
}

it('denies owner preview access to guests, staff, and inactive owners', function (): void {
    [$category, $product] = makePreviewDraftFixture();

    $this->get('/owner-preview/enter')->assertRedirect('/admin/login');

    $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
    $this->actingAs($staff)->get('/owner-preview/enter')->assertForbidden();

    $inactiveOwner = User::factory()->owner()->inactive()->create();
    $this->actingAs($inactiveOwner)->get('/owner-preview/enter')->assertForbidden();

    $this->actingAs($staff)->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerPreview', false)
            ->has('latestProducts', 0)
            ->has('categories', 0));

    $this->actingAs($staff)->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 0));

    $this->actingAs($staff)->get('/categories/'.$category->slug)->assertNotFound();
    $this->actingAs($staff)->get('/products/'.$product->slug)->assertNotFound();
});

it('shows draft catalog items to authorized owners/admins only while preview mode is active', function (): void {
    [$category, $product] = makePreviewDraftFixture();
    $owner = User::factory()->owner()->create();

    // Even as an authenticated owner, public catalog hides drafts until preview is explicitly entered.
    $this->actingAs($owner)->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerPreview', false)
            ->has('products.data', 0));
    $this->actingAs($owner)->get('/products/'.$product->slug)->assertNotFound();

    $this->actingAs($owner)
        ->get('/owner-preview/enter?to=/products')
        ->assertRedirect('/products');

    $this->actingAs($owner)
        ->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerPreview', true)
            ->has('products.data', 1)
            ->where('products.data.0.name', $product->name)
            ->where('products.data.0.image_url', '/storage/products/initial/shmri-pc-07.jpg'));

    $this->actingAs($owner)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerPreview', true)
            ->has('categories', 1)
            ->where('categories.0.name', $category->name));

    $this->actingAs($owner)
        ->get('/categories/'.$category->slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));

    $this->actingAs($owner)
        ->get('/products/'.$product->slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.name', $product->name)
            ->where('product.image_url', '/storage/products/initial/shmri-pc-07.jpg'));

    // Exiting preview immediately hides draft content again.
    $this->actingAs($owner)->post('/owner-preview/exit')->assertRedirect('/');
    $this->actingAs($owner)->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerPreview', false)
            ->has('products.data', 0));
    $this->actingAs($owner)->get('/products/'.$product->slug)->assertNotFound();
});

it('allows active admins to enter owner preview mode', function (): void {
    [, $product] = makePreviewDraftFixture();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/owner-preview/enter')
        ->assertRedirect('/');

    $this->actingAs($admin)
        ->get('/products/'.$product->slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerPreview', true)
            ->where('product.name', $product->name));
});
