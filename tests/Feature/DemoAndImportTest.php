<?php

use App\Models\Category;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('seeds labelled demo data idempotently outside production', function (): void {
    (new DemoDataSeeder)->run();
    (new DemoDataSeeder)->run();

    expect(Product::query()->where('sku', 'like', 'DEMO-%')->count())->toBe(2)
        ->and(Product::query()->where('sku', 'DEMO-001')->value('name'))->toContain('تجريبي')
        ->and(Category::query()->where('slug', 'demo-category')->count())->toBe(1);
});

it('blocks demo seeding in production and keeps it off by default', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => (new DemoDataSeeder)->run())->toThrow(RuntimeException::class);

        config(['store.seed_demo' => true]);
        (new DatabaseSeeder)->run();
        expect(Product::query()->count())->toBe(0);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
        config(['store.seed_demo' => false]);
    }

    // Flag off: DatabaseSeeder seeds nothing even in testing.
    (new DatabaseSeeder)->run();
    expect(Product::query()->count())->toBe(0);
});

function makeImportFixture(): array
{
    $dir = sys_get_temp_dir().'/shmri-import-'.uniqid();
    mkdir($dir, 0777, true);

    foreach (['a.jpg', 'b.jpg'] as $file) {
        $image = imagecreatetruecolor(1600, 900);
        $green = imagecolorallocate($image, 0, 102, 56);
        imagefill($image, 0, 0, $green);
        imagejpeg($image, $dir.'/'.$file, 90);
        imagedestroy($image);
    }

    $manifest = $dir.'/manifest.json';
    file_put_contents($manifest, json_encode([
        'categories' => [['slug' => 'test-cups', 'name' => 'أكواب اختبار', 'sort_order' => 1]],
        'products' => [
            ['key' => 'DRAFT-IMG-T1', 'file' => 'a.jpg', 'name' => 'منتج مسودة أول', 'slug' => 'draft-one', 'category' => 'test-cups', 'specifications' => ['حالة البيانات' => 'مسودة']],
            ['key' => 'DRAFT-IMG-T2', 'file' => 'b.jpg', 'name' => 'منتج مسودة ثانٍ', 'slug' => 'draft-two', 'category' => 'test-cups', 'specifications' => ['حالة البيانات' => 'مسودة']],
            ['key' => 'DRAFT-IMG-T3', 'file' => 'missing.jpg', 'name' => 'مفقود', 'slug' => 'draft-missing', 'category' => 'test-cups'],
        ],
    ], JSON_UNESCAPED_UNICODE));

    return [$dir, $manifest];
}

it('imports draft products from local photos idempotently with optimized images', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    [$dir, $manifest] = makeImportFixture();

    $this->artisan('shmri:import-initial-catalog', ['--path' => $dir, '--manifest' => $manifest])
        ->assertSuccessful();
    // Re-running must not duplicate.
    $this->artisan('shmri:import-initial-catalog', ['--path' => $dir, '--manifest' => $manifest])
        ->assertSuccessful();

    expect(Product::query()->where('sku', 'like', 'DRAFT-IMG-T%')->count())->toBe(2)
        ->and(Category::query()->where('slug', 'test-cups')->count())->toBe(1);

    $product = Product::query()->where('sku', 'DRAFT-IMG-T1')->firstOrFail();
    expect($product->status)->toBe('draft')
        ->and($product->price_type)->toBe('inquiry')
        ->and($product->price)->toBeNull()
        ->and($product->stock_quantity)->toBe(0)
        ->and($product->category->is_active)->toBeFalse()
        ->and($product->image_path)->toBe('products/initial/draft-img-t1.jpg');

    Storage::disk('public')->assertExists('products/initial/draft-img-t1.jpg');
    Storage::disk('local')->assertExists('import-originals/initial-catalog/DRAFT-IMG-T1.jpg');

    // Derivative is resized to at most 1200px wide.
    $derivative = Storage::disk('public')->get('products/initial/draft-img-t1.jpg');
    $size = getimagesizefromstring($derivative);
    expect($size[0])->toBeLessThanOrEqual(1200);

    // Draft + inactive category: invisible to visitors.
    $this->get('/products/draft-one')->assertNotFound();
    $this->get('/products')->assertOk()->assertDontSee('منتج مسودة أول');

    // Owner reviews, activates the category and publishes: now visible with image.
    $product->category->update(['is_active' => true]);
    $product->update(['status' => 'published', 'published_at' => now()]);
    $this->get('/products/draft-one')->assertOk()->assertSee('draft-one', false);
});

it('refuses the initial import in production without explicit confirmation', function (): void {
    [$dir, $manifest] = makeImportFixture();

    app()->detectEnvironment(fn (): string => 'production');
    try {
        $this->artisan('shmri:import-initial-catalog', ['--path' => $dir, '--manifest' => $manifest])
            ->assertFailed();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }

    expect(Product::query()->count())->toBe(0);
});
