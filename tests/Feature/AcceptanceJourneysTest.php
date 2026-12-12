<?php

use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderService;
use App\Services\Payments\PaymentLedgerService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function accEnableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales',
        'sales_enabled' => true,
        'pickup_enabled' => true,
        'delivery_enabled' => true,
        'cod_enabled' => true,
    ], $extra));
}

function accOrder(array $payload = [], string $price = '120.00', int $stock = 5): Order
{
    $product = Product::factory()->create([
        'price_type' => 'fixed',
        'price' => $price,
        'stock_quantity' => $stock,
    ]);
    $session = new Store('acc-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, 2);

    return app(CheckoutService::class)->placeOrder($session, array_merge([
        'guest_name' => 'عميل قبول',
        'guest_phone' => '0501234567',
        'guest_email' => 'acceptance@example.test',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], $payload), 'acc-'.uniqid())['order'];
}

// Journey 3+4: COD from checkout to collection in the ledger, with stock
// reserved, issued exactly once, delivered, completed and fully collected.
it('acceptance: COD journey reserves, issues, delivers, completes and collects into the ledger', function (): void {
    accEnableSales();
    DeliveryZone::query()->create([
        'name' => 'داخل المدينة', 'fee' => '20.00', 'is_active' => true,
        'free_delivery_included' => true, 'delivery_time_text' => 'يوما عمل',
    ]);
    $admin = User::factory()->admin()->create();

    $order = accOrder([
        'fulfillment_method' => 'delivery',
        'shipping_zone' => 'داخل المدينة',
        'guest_address' => 'حي النرجس، الرياض',
        'payment_method' => 'cash_on_delivery',
    ]);
    // 2 x 120 + 20 zone fee; below the free-delivery threshold.
    expect((string) $order->total)->toBe('260.00')
        ->and($order->reservation_status)->toBe('active')
        ->and($order->payment_status)->toBe('unpaid');

    $orders = app(OrderService::class);
    $orders->confirm($order, $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);

    $product = Product::query()->findOrFail($order->items->first()->product_id);
    expect($product->stock_quantity)->toBe(3)
        ->and(StockMovement::query()->where('order_id', $order->id)->count())->toBeGreaterThan(0)
        ->and($order->fresh()->reservation_status)->toBe('issued');

    $orders->deliver($order->fresh(), $admin);
    expect($order->fresh()->status)->toBe('completed')
        ->and($order->fresh()->fulfillment_status)->toBe('delivered')
        ->and($order->fresh()->payment_status)->toBe('unpaid');

    $ledger = app(PaymentLedgerService::class);
    $record = $ledger->recordCollection($order->fresh(), '260.00', 'cash_on_delivery', 'COD-ACC-1', $admin);

    expect($record->user_id)->toBe($admin->id)
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and($ledger->summary($order->fresh())['remaining'])->toBe('0.00')
        ->and($ledger->summary($order->fresh())['collected'])->toBe('260.00');
});

// Journey 3: bank transfer stays unpaid until the admin books the received
// transfer; dispatch is blocked before full payment, then the order flows.
it('acceptance: bank transfer journey blocks dispatch until collected, then completes', function (): void {
    accEnableSales([
        'bank_transfer_enabled' => true,
        'bank_transfer_instructions' => 'حوّل إلى حساب المؤسسة ثم أرسل الإيصال.',
    ]);
    $admin = User::factory()->admin()->create();

    $order = accOrder(['payment_method' => 'bank_transfer']);
    expect((string) $order->total)->toBe('240.00')
        ->and($order->payment_status)->toBe('unpaid');

    $orders = app(OrderService::class);
    $orders->confirm($order, $admin);
    expect(fn () => $orders->dispatch($order->fresh(), $admin))->toThrow(Exception::class);

    $ledger = app(PaymentLedgerService::class);
    $ledger->recordCollection($order->fresh(), '240.00', 'bank_transfer', 'TRX-ACC-1', $admin);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($ledger->summary($order->fresh())['remaining'])->toBe('0.00');

    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    $orders->completePickup($order->fresh(), $admin);
    expect($order->fresh()->status)->toBe('completed')
        ->and($order->fresh()->fulfillment_status)->toBe('picked_up');
});

// Journey 8: re-running the initial import with --publish cleans the exact
// import-generated internal description (even on published products) to the
// manifest's real product description, and never touches owner edits.
it('acceptance: re-import cleans internal generated descriptions without overwriting owner edits', function (): void {
    Storage::fake('public');
    Storage::fake('local');

    $dir = sys_get_temp_dir().'/shmri-acc-'.uniqid();
    mkdir($dir, 0777, true);
    $image = imagecreatetruecolor(40, 40);
    imagejpeg($image, $dir.'/cup.jpg', 90);
    imagedestroy($image);

    $manifest = $dir.'/manifest.json';
    file_put_contents($manifest, json_encode([
        'categories' => [[
            'name' => 'أكواب ورقية', 'slug' => 'paper-cups', 'sort_order' => 1,
            'description' => 'أكواب ورقية للمشروبات الساخنة والباردة.',
        ]],
        'products' => [
            [
                'key' => 'ACC-CUP-1', 'file' => 'cup.jpg', 'category' => 'paper-cups',
                'name' => 'كوب ورقي أسود', 'slug' => 'acc-black-cup',
                'short_description' => 'كوب ورقي باللون الأسود.',
            ],
            [
                'key' => 'ACC-CUP-2', 'file' => 'cup.jpg', 'category' => 'paper-cups',
                'name' => 'كوب ورقي أحمر', 'slug' => 'acc-red-cup',
                'short_description' => 'كوب ورقي باللون الأحمر.',
            ],
        ],
    ], JSON_UNESCAPED_UNICODE));

    $category = Category::factory()->create([
        'slug' => 'paper-cups', 'is_active' => true,
        'description' => 'تصنيف مقترح من صور المنتجات الأولية — يحتاج مراجعة المالك وتفعيله قبل النشر.',
    ]);
    Product::factory()->create([
        'sku' => 'ACC-CUP-1', 'category_id' => $category->id, 'status' => 'published',
        'published_at' => now(),
        'short_description' => 'منتج من كتالوج مؤسسة سعود الشمري للبلاستيك — السعر والكمية ووحدة البيع تُؤكد عند الاستفسار.',
    ]);
    Product::factory()->create([
        'sku' => 'ACC-CUP-2', 'category_id' => $category->id, 'status' => 'published',
        'published_at' => now(),
        'short_description' => 'وصف كتبه المالك بنفسه.',
    ]);

    $this->artisan('shmri:import-initial-catalog', [
        '--path' => $dir, '--manifest' => $manifest, '--publish' => true,
    ])->assertSuccessful();

    expect(Product::query()->where('sku', 'ACC-CUP-1')->value('short_description'))
        ->toBe('كوب ورقي باللون الأسود.')
        ->and(Product::query()->where('sku', 'ACC-CUP-2')->value('short_description'))
        ->toBe('وصف كتبه المالك بنفسه.')
        ->and($category->fresh()->description)
        ->toBe('أكواب ورقية للمشروبات الساخنة والباردة.')
        ->and(Product::query()->count())->toBe(2);

    // Idempotent: a second run changes nothing.
    $this->artisan('shmri:import-initial-catalog', [
        '--path' => $dir, '--manifest' => $manifest, '--publish' => true,
    ])->assertSuccessful();
    expect(Product::query()->count())->toBe(2)
        ->and(Product::query()->where('sku', 'ACC-CUP-1')->value('short_description'))
        ->toBe('كوب ورقي باللون الأسود.');
});
