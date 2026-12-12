<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('exports and imports categories, products, gallery images, and physical media files', function (): void {
    Storage::fake('public');

    $category = Category::query()->create([
        'name' => 'أكواب ورقية',
        'slug' => 'paper-cups',
        'sort_order' => 1,
        'is_active' => false,
    ]);

    $mainBytes = 'FAKE-MAIN-IMAGE-BYTES-123';
    $galleryBytes = 'FAKE-GALLERY-IMAGE-BYTES-456';
    Storage::disk('public')->put('products/initial/sample-main.jpg', $mainBytes);
    Storage::disk('public')->put('products/gallery/sample-side.jpg', $galleryBytes);

    $product = Product::query()->create([
        'category_id' => $category->id,
        'sku' => 'BUNDLE-01',
        'name' => 'كوب ورقي للتصدير',
        'slug' => 'bundle-cup',
        'unit_label' => 'كرتون',
        'price_type' => 'inquiry',
        'stock_quantity' => 0,
        'image_path' => 'products/initial/sample-main.jpg',
        'status' => 'draft',
    ]);

    ProductImage::query()->create([
        'product_id' => $product->id,
        'image_path' => 'products/gallery/sample-side.jpg',
        'alt_text' => 'صورة جانبية',
        'sort_order' => 1,
    ]);

    $bundlePath = sys_get_temp_dir().'/shmri-bundle-'.uniqid().'.zip';

    try {
        $this->artisan('shmri:export-catalog', ['output' => $bundlePath])
            ->assertSuccessful();

        expect(is_file($bundlePath))->toBeTrue();

        // Wipe product rows, soft-delete category, and reset public disk cleanly before re-importing.
        ProductImage::query()->delete();
        Product::withTrashed()->forceDelete();
        Category::query()->delete();
        Storage::fake('public');

        $this->artisan('shmri:import-catalog', ['bundle' => $bundlePath])
            ->assertSuccessful();

        Storage::disk('public')->assertExists('products/initial/sample-main.jpg');
        Storage::disk('public')->assertExists('products/gallery/sample-side.jpg');
        expect(Storage::disk('public')->get('products/initial/sample-main.jpg'))->toBe($mainBytes)
            ->and(Storage::disk('public')->get('products/gallery/sample-side.jpg'))->toBe($galleryBytes);

        $restored = Product::query()->with(['category', 'images'])->where('sku', 'BUNDLE-01')->firstOrFail();
        expect($restored->name)->toBe('كوب ورقي للتصدير')
            ->and($restored->category?->slug)->toBe('paper-cups')
            ->and($restored->images)->toHaveCount(1)
            ->and($restored->images->first()->alt_text)->toBe('صورة جانبية');
    } finally {
        if (is_file($bundlePath)) {
            @unlink($bundlePath);
        }
    }
});

it('fails export when referenced image files are missing on disk', function (): void {
    Storage::fake('public');

    Product::query()->create([
        'sku' => 'BUNDLE-MISSING',
        'name' => 'منتج بصورة مفقودة',
        'slug' => 'bundle-missing',
        'unit_label' => 'قطعة',
        'price_type' => 'inquiry',
        'stock_quantity' => 0,
        'image_path' => 'products/initial/missing-file.jpg',
        'status' => 'draft',
    ]);

    $bundlePath = sys_get_temp_dir().'/shmri-bundle-missing-'.uniqid().'.zip';

    $this->artisan('shmri:export-catalog', ['output' => $bundlePath])
        ->assertFailed();

    expect(is_file($bundlePath))->toBeFalse();
});

it('refuses catalog bundle import in production unless explicitly confirmed', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    try {
        $this->artisan('shmri:import-catalog', ['bundle' => 'non-existent.zip'])
            ->assertFailed();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});
