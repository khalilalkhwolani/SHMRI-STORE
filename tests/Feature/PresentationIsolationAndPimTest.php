<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StockMovement;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\StoreSettings;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function merchantProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'inquiry',
        'price' => null,
        'stock_quantity' => 0,
        'unit_label' => 'كرتون',
    ], $attributes));
}

function pimSession(): Store
{
    $session = new Store('pim-'.uniqid(), new ArraySessionHandler(120));
    $session->start();

    return $session;
}

function enableMerchantSales(): void
{
    app(StoreSettings::class)->update([
        'mode' => 'sales', 'sales_enabled' => true,
        'pickup_enabled' => true, 'cod_enabled' => true,
    ]);
}

// ---------- Phase 1: presentation isolation ----------

it('presentation on/off never changes merchant product, price, stock or settings', function (): void {
    $settings = app(StoreSettings::class);
    // Owner-configured settings that presentation must restore exactly.
    $settings->update([
        'mode' => 'inquiry', 'sales_enabled' => false,
        'cod_enabled' => true, 'bank_transfer_enabled' => false,
        'bank_transfer_instructions' => 'تعليمات المالك الأصلية',
        'pickup_enabled' => false,
    ]);

    $approved = merchantProduct([
        'price_type' => 'fixed', 'price' => '77.50', 'stock_quantity' => 12,
        'size_label' => '7 أونصات', 'pack_quantity' => 50,
    ]);
    $inquiry = merchantProduct(['unit_label' => 'حسب الاستفسار']);
    $before = Product::query()->merchant()->orderBy('id')
        ->get(['id', 'price', 'price_type', 'stock_quantity', 'reserved_quantity', 'unit_label'])
        ->map(fn (Product $p): array => $p->getAttributes())->all();

    $this->artisan('shmri:presentation')->assertSuccessful();
    $this->artisan('shmri:presentation')->assertSuccessful(); // idempotent re-enable

    expect(Product::query()->presentation()->count())->toBe(2)
        ->and(Product::query()->published()->where('is_presentation', false)->count())->toBe(0);

    // Approved merchant price is mirrored; inquiry product gets a
    // generated price only on its copy.
    $approvedCopy = Product::query()->presentation()->where('presentation_source_id', $approved->id)->firstOrFail();
    $inquiryCopy = Product::query()->presentation()->where('presentation_source_id', $inquiry->id)->firstOrFail();
    expect((string) $approvedCopy->price)->toBe('77.50')
        ->and($approvedCopy->presentation_price)->toBeNull()
        ->and($inquiryCopy->price)->not->toBeNull()
        ->and($inquiryCopy->unit_label)->toBe('وحدة');

    // Owner edits the copy price; re-enabling preserves the edit.
    $inquiryCopy->update(['price' => '33.00']);
    $this->artisan('shmri:presentation')->assertSuccessful();
    expect((string) $inquiryCopy->fresh()->price)->toBe('33.00');

    $this->artisan('shmri:presentation', ['--off' => true])->assertSuccessful();

    $after = Product::query()->merchant()->orderBy('id')
        ->get(['id', 'price', 'price_type', 'stock_quantity', 'reserved_quantity', 'unit_label'])
        ->map(fn (Product $p): array => $p->getAttributes())->all();
    expect($after)->toBe($before)
        ->and(StockMovement::query()->whereIn('product_id', [$approved->id, $inquiry->id])->count())->toBe(0);

    $settings = app(StoreSettings::class);
    expect($settings->mode())->toBe('inquiry')
        ->and($settings->salesEnabled())->toBeFalse()
        ->and((bool) $settings->get('cod_enabled'))->toBeTrue()
        ->and((bool) $settings->get('bank_transfer_enabled'))->toBeFalse()
        ->and($settings->get('bank_transfer_instructions'))->toBe('تعليمات المالك الأصلية')
        ->and($settings->get('presentation_snapshot'))->toBeNull()
        ->and(Product::query()->published()->where('is_presentation', true)->count())->toBe(0);
});

it('legacy presentation data on merchant rows is cleaned without erasing owner edits', function (): void {
    // Untouched generated price + generated stock: both reverted.
    $legacy = merchantProduct(['stock_quantity' => 50]);
    $generated = number_format(25 + ($legacy->id % 8) * 5, 2, '.', '');
    $legacy->update([
        'price_type' => 'fixed', 'price' => $generated,
        'specifications' => ['demo_price' => true, 'المادة' => 'ورق'],
    ]);
    StockMovement::query()->create([
        'product_id' => $legacy->id, 'type' => 'in', 'quantity_delta' => 50,
        'reserved_delta' => 0, 'reference' => 'demo-commerce', 'note' => 'تهيئة مخزون العرض',
    ]);

    // Owner edited the price after legacy presentation: price is kept.
    $edited = merchantProduct(['stock_quantity' => 60]);
    $edited->update([
        'price_type' => 'fixed', 'price' => '99.00',
        'specifications' => ['demo_price' => true],
    ]);
    StockMovement::query()->create([
        'product_id' => $edited->id, 'type' => 'in', 'quantity_delta' => 50,
        'reserved_delta' => 0, 'reference' => 'demo-commerce', 'note' => 'تهيئة مخزون العرض',
    ]);

    $this->artisan('shmri:presentation')->assertSuccessful();
    $this->artisan('shmri:presentation', ['--off' => true])->assertSuccessful();

    $legacy->refresh();
    $edited->refresh();
    expect($legacy->price_type)->toBe('inquiry')
        ->and($legacy->price)->toBeNull()
        ->and($legacy->stock_quantity)->toBe(0)
        ->and($legacy->specifications)->toBe(['المادة' => 'ورق'])
        ->and($edited->price_type)->toBe('fixed')
        ->and((string) $edited->price)->toBe('99.00')
        // 60 on hand - 50 generated = the owner's own 10 remain.
        ->and($edited->stock_quantity)->toBe(10);
});

it('presentation records are invisible in merchant mode and production, and never exported', function (): void {
    Storage::fake('public');
    $merchant = merchantProduct();
    (new DemoDataSeeder)->run();
    $this->artisan('shmri:presentation')->assertSuccessful();
    $this->artisan('shmri:presentation', ['--off' => true])->assertSuccessful();

    expect(Product::query()->published()->pluck('sku')->all())->toBe([$merchant->sku]);
    $this->get('/products')->assertOk()->assertDontSee('تجريبي');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('presentation')->assertDontSee('demo-product');

    // Even with the flag stale-on, production hides presentation data
    // and blocks purchase of copies.
    app(StoreSettings::class)->update(['demo_commerce_enabled' => true]);
    $copy = Product::query()->presentation()->whereNotNull('presentation_source_id')->firstOrFail();
    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(Product::query()->published()->where('is_presentation', true)->count())->toBe(0)
            ->and($copy->fresh()->isPurchasable())->toBeFalse()
            ->and(app(StoreSettings::class)->demoCommerceEnabled())->toBeFalse();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
        app(StoreSettings::class)->update(['demo_commerce_enabled' => false]);
    }

    $bundle = sys_get_temp_dir().'/shmri-isolation-'.uniqid().'.zip';
    try {
        $this->artisan('shmri:export-catalog', ['output' => $bundle])->assertSuccessful();
        $zip = new ZipArchive;
        $zip->open($bundle);
        $manifest = json_decode((string) $zip->getFromName('catalog.json'), true);
        expect($zip->getFromName('README-IMPORT-AR.txt'))->not->toBeFalse()
            ->and(collect($manifest['products'])->pluck('sku')->all())->toBe([$merchant->sku])
            ->and(collect($manifest['categories'])->pluck('slug'))->not->toContain('demo-category');
        $zip->close();
    } finally {
        @unlink($bundle);
    }
});

it('bundle import refuses presentation records in every environment', function (): void {
    $bundle = sys_get_temp_dir().'/shmri-pres-bundle-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($bundle, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('catalog.json', (string) json_encode([
        'categories' => [],
        'products' => [[
            'sku' => 'PRES-SECRET', 'name' => 'نسخة عرض', 'slug' => 'pres-secret',
            'price_type' => 'fixed', 'price' => '25.00', 'stock_quantity' => 50,
            'unit_label' => 'وحدة', 'status' => 'published',
        ]],
    ], JSON_UNESCAPED_UNICODE));
    $zip->close();

    try {
        $this->artisan('shmri:import-catalog', ['bundle' => $bundle])->assertFailed();
        expect(Product::query()->count())->toBe(0);
    } finally {
        @unlink($bundle);
    }
});

// ---------- Phase 2: PIM + purchasability ----------

it('purchase requires approved price, sale unit and known stock', function (): void {
    enableMerchantSales();
    $base = ['price_type' => 'fixed', 'price' => '40.00', 'stock_quantity' => 10, 'unit_label' => 'كرتون'];

    $cases = [
        'inquiry price' => merchantProduct(['price_type' => 'inquiry', 'price' => null, 'stock_quantity' => 10]),
        'zero price' => merchantProduct([...$base, 'price' => '0.00']),
        'placeholder unit' => merchantProduct([...$base, 'unit_label' => 'حسب الاستفسار']),
        'unknown stock' => merchantProduct([...$base, 'stock_tracked' => false]),
        'inactive category' => merchantProduct([...$base, 'category_id' => Category::factory()->create(['is_active' => false])->id]),
    ];

    foreach ($cases as $label => $product) {
        expect($product->isPurchasable())->toBeFalse($label);
        expect(fn () => app(CartService::class)->add(pimSession(), $product, 1))
            ->toThrow(ValidationException::class);
    }

    $ready = merchantProduct($base);
    expect($ready->isPurchasable())->toBeTrue();
    $session = pimSession();
    app(CartService::class)->add($session, $ready, 1);
    expect(app(CartService::class)->count($session))->toBe(1);
});

it('min order quantity and order multiple are enforced in cart and checkout', function (): void {
    enableMerchantSales();
    $product = merchantProduct([
        'price_type' => 'fixed', 'price' => '40.00', 'stock_quantity' => 100,
        'min_order_quantity' => 10, 'order_multiple' => 5,
        'size_label' => '7 أونصات', 'color_label' => 'أبيض', 'pack_quantity' => 50,
        'price_unit_label' => 'لكل كرتون',
    ]);
    expect($product->minimumValidQuantity())->toBe(10);

    $cart = app(CartService::class);
    $session = pimSession();
    expect(fn () => $cart->add($session, $product, 5))->toThrow(ValidationException::class); // below min
    expect(fn () => $cart->add($session, $product, 12))->toThrow(ValidationException::class); // not multiple
    $cart->add($session, $product, 10);
    expect(fn () => $cart->update($session, $product->id, 11))->toThrow(ValidationException::class);
    $cart->update($session, $product->id, 15);

    // Rules tightened after adding: checkout re-validates server-side.
    $product->update(['order_multiple' => 10]);
    expect($cart->detailed($session)['has_issues'])->toBeTrue();
    expect(fn () => app(CheckoutService::class)->placeOrder($session, [
        'guest_name' => 'عميل', 'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup', 'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], 'pim-key-'.uniqid()))->toThrow(ValidationException::class);
    expect(Order::query()->count())->toBe(0);

    // Null rules stay disabled (no assumed values).
    $plain = merchantProduct(['price_type' => 'fixed', 'price' => '10.00', 'stock_quantity' => 5]);
    expect($plain->min_order_quantity)->toBeNull()
        ->and($plain->order_multiple)->toBeNull()
        ->and($plain->quantityIssue(1))->toBeNull();
});

it('re-import protects owner price, stock, image and edits, and is idempotent', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('products/main.jpg', 'ORIGINAL-BYTES');
    Storage::disk('public')->put('products/gallery.jpg', 'GALLERY-BYTES');
    $category = Category::query()->create([
        'name' => 'أكواب', 'slug' => 'cups', 'sort_order' => 1, 'is_active' => true,
    ]);
    $product = Product::query()->create([
        'category_id' => $category->id, 'sku' => 'PIM-01', 'name' => 'كوب أصلي',
        'slug' => 'pim-cup', 'unit_label' => 'كرتون', 'price_type' => 'fixed',
        'price' => '55.00', 'stock_quantity' => 0, 'image_path' => 'products/main.jpg',
        'status' => 'published', 'published_at' => now(),
        'size_label' => '7 أونصات', 'pack_quantity' => 50, 'min_order_quantity' => 5,
    ]);
    app(InventoryService::class)->adjust($product, 20, null, 'رصيد المالك', 'owner-opening');
    ProductImage::query()->create([
        'product_id' => $product->id, 'image_path' => 'products/gallery.jpg',
        'alt_text' => 'وصف المالك', 'sort_order' => 3,
    ]);

    $bundle = sys_get_temp_dir().'/shmri-reimport-'.uniqid().'.zip';
    try {
        $this->artisan('shmri:export-catalog', ['output' => $bundle])->assertSuccessful();

        // Owner edits after export; the disk image is replaced too.
        $product->update(['name' => 'اسم عدّله المالك', 'price' => '88.00', 'min_order_quantity' => 9]);
        app(InventoryService::class)->adjust($product->fresh(), 5, null, 'إضافة مالك', 'owner-topup');
        Storage::disk('public')->put('products/main.jpg', 'OWNER-REPLACED-BYTES');

        // Default re-import: create-only, nothing changes.
        $this->artisan('shmri:import-catalog', ['bundle' => $bundle])->assertSuccessful();
        $product->refresh();
        expect($product->name)->toBe('اسم عدّله المالك')
            ->and((string) $product->price)->toBe('88.00')
            ->and($product->stock_quantity)->toBe(25)
            ->and(Storage::disk('public')->get('products/main.jpg'))->toBe('OWNER-REPLACED-BYTES')
            ->and(Product::query()->where('sku', 'PIM-01')->count())->toBe(1)
            ->and(ProductImage::query()->where('product_id', $product->id)->count())->toBe(1)
            ->and(ProductImage::query()->where('product_id', $product->id)->value('alt_text'))->toBe('وصف المالك');

        // Overwrite syncs description only; commercial fields stay protected.
        $this->artisan('shmri:import-catalog', ['bundle' => $bundle, '--overwrite' => true])->assertSuccessful();
        $product->refresh();
        expect($product->name)->toBe('كوب أصلي')
            ->and((string) $product->price)->toBe('88.00')
            ->and($product->stock_quantity)->toBe(25)
            ->and($product->min_order_quantity)->toBe(9)
            ->and($product->status)->toBe('published')
            ->and(Storage::disk('public')->get('products/main.jpg'))->toBe('OWNER-REPLACED-BYTES');
    } finally {
        @unlink($bundle);
    }
});

it('bundle restore onto a fresh catalog carries PIM fields and opening stock as a movement', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('products/restore.jpg', 'RESTORE-BYTES');
    $product = Product::query()->create([
        'sku' => 'PIM-RESTORE', 'name' => 'منتج استعادة', 'slug' => 'pim-restore',
        'unit_label' => 'ربطة', 'price_type' => 'fixed', 'price' => '30.00',
        'stock_quantity' => 0, 'image_path' => 'products/restore.jpg',
        'status' => 'published', 'published_at' => now(),
        'size_label' => '9 أونصات', 'color_label' => 'أسود', 'pack_quantity' => 25,
        'price_unit_label' => 'لكل ربطة', 'min_order_quantity' => 4, 'order_multiple' => 2,
    ]);
    app(InventoryService::class)->adjust($product, 14, null, 'رصيد', 'opening');

    $bundle = sys_get_temp_dir().'/shmri-restore-'.uniqid().'.zip';
    try {
        $this->artisan('shmri:export-catalog', ['output' => $bundle])->assertSuccessful();
        ProductImage::query()->delete();
        StockMovement::query()->delete();
        Product::withTrashed()->forceDelete();
        Storage::fake('public');

        $this->artisan('shmri:import-catalog', ['bundle' => $bundle])->assertSuccessful();
        $restored = Product::query()->where('sku', 'PIM-RESTORE')->firstOrFail();
        expect($restored->size_label)->toBe('9 أونصات')
            ->and($restored->color_label)->toBe('أسود')
            ->and($restored->pack_quantity)->toBe(25)
            ->and($restored->price_unit_label)->toBe('لكل ربطة')
            ->and($restored->min_order_quantity)->toBe(4)
            ->and($restored->order_multiple)->toBe(2)
            ->and($restored->stock_quantity)->toBe(14)
            ->and($restored->reserved_quantity)->toBe(0)
            ->and(StockMovement::query()->where('product_id', $restored->id)
                ->where('reference', 'catalog-import')->sum('quantity_delta'))->toBe(14)
            ->and(Storage::disk('public')->get('products/restore.jpg'))->toBe('RESTORE-BYTES');
    } finally {
        @unlink($bundle);
    }
});
