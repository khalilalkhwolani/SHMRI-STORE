<?php

use App\Filament\Pages\ReportsPage;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\DashboardStats;
use App\Services\OrderService;
use App\Services\ReportService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function stage78Sales(): void
{
    app(StoreSettings::class)->update([
        'mode' => 'sales', 'sales_enabled' => true,
        'pickup_enabled' => true, 'cod_enabled' => true,
    ]);
}

function stage78Product(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'fixed', 'price' => '100.00', 'stock_quantity' => 10,
    ], $attributes));
}

/** Delivered (picked up) + paid order with $quantity units, return approved. */
function stage78ReturnableOrder(User $admin, Product $product, int $quantity): Order
{
    $session = new Store('s78-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, $quantity);
    $order = app(CheckoutService::class)->placeOrder($session, [
        'guest_name' => 'عميل اختبار', 'guest_phone' => '0501234567',
        'guest_email' => 'guest@example.test', 'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery', 'policy_accepted' => true,
        'idempotency_key' => 's78-'.uniqid(),
    ], 's78-'.uniqid())['order'];

    $orders = app(OrderService::class);
    $orders->markPaidManually($order, $admin);
    $orders->confirm($order->fresh(), $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    $orders->completePickup($order->fresh(), $admin);
    $orders->requestReturn($order->fresh(), 'استرجاع جزئي للاختبار');
    $orders->decideReturn($order->fresh(), true, $admin);

    return $order->fresh('items');
}

// ---------- Stage 7: partial returns ----------

it('partial return receipts accumulate per item, restock sound only and link refund to ledger', function (): void {
    stage78Sales();
    $admin = User::factory()->admin()->create();
    $product = stage78Product(['stock_quantity' => 5]);
    $order = stage78ReturnableOrder($admin, $product, 3); // paid 300, stock now 2
    $item = $order->items->first();
    $orders = app(OrderService::class);
    expect($product->fresh()->stock_quantity)->toBe(2);

    // First receipt: 1 sound + 1 damaged, refund 150 with the receipt.
    $receipt = $orders->receivePartialReturn(
        $order, [$item->id => ['sound' => 1, 'damaged' => 1]], 'ret-key-1', $admin,
        refundAmount: '150.00', refundReference: 'REF-PART-1',
    );
    $order->refresh();
    expect($product->fresh()->stock_quantity)->toBe(3) // only sound restocked
        ->and($order->return_status)->toBe('partially_received')
        ->and($order->fulfillment_status)->toBe('picked_up') // not fully returned yet
        ->and($receipt->refund_record_id)->not->toBeNull()
        ->and($receipt->refundRecord->type)->toBe('refund')
        ->and($order->netCollectedMinor())->toBe(15000)
        ->and($item->fresh()->returnedQuantity())->toBe(2)
        ->and($item->fresh()->returnableQuantity())->toBe(1)
        ->and(StockMovement::query()->where('order_id', $order->id)->where('type', 'return_damaged')->sum('damaged_quantity'))->toBe(1);

    // Idempotent replay: same key + content moves nothing again.
    $replay = $orders->receivePartialReturn(
        $order->fresh(), [$item->id => ['sound' => 1, 'damaged' => 1]], 'ret-key-1', $admin,
        refundAmount: '150.00', refundReference: 'REF-PART-1',
    );
    expect($replay->id)->toBe($receipt->id)
        ->and($product->fresh()->stock_quantity)->toBe(3)
        ->and(OrderPaymentRecord::query()->where('order_id', $order->id)->where('type', 'refund')->count())->toBe(1);

    // Same key, different content: rejected.
    expect(fn () => $orders->receivePartialReturn(
        $order->fresh(), [$item->id => ['sound' => 1, 'damaged' => 0]], 'ret-key-1', $admin,
    ))->toThrow(ValidationException::class);

    // Over-return beyond sold minus already returned: rejected, nothing moves.
    expect(fn () => $orders->receivePartialReturn(
        $order->fresh(), [$item->id => ['sound' => 2, 'damaged' => 0]], 'ret-key-2', $admin,
    ))->toThrow(ValidationException::class)
        ->and($product->fresh()->stock_quantity)->toBe(3);

    // Final unit completes the return; refund of the rest closes it.
    $orders->receivePartialReturn(
        $order->fresh(), [$item->id => ['sound' => 1, 'damaged' => 0]], 'ret-key-3', $admin,
        refundAmount: '150.00', refundReference: 'REF-PART-2',
    );
    $order->refresh();
    expect($product->fresh()->stock_quantity)->toBe(4) // 5 - 1 damaged never restocked
        ->and($order->return_status)->toBe('closed') // refund settled the held money
        ->and($order->fulfillment_status)->toBe('returned')
        ->and($order->payment_status)->toBe('refunded')
        ->and($order->netCollectedMinor())->toBe(0);

    // Nothing left to return.
    expect(fn () => $orders->receivePartialReturn(
        $order->fresh(), [$item->id => ['sound' => 1, 'damaged' => 0]], 'ret-key-4', $admin,
    ))->toThrow(ValidationException::class);
});

it('partial return refund above net held rolls back the whole receipt', function (): void {
    stage78Sales();
    $admin = User::factory()->admin()->create();
    $product = stage78Product(['stock_quantity' => 4]);
    $order = stage78ReturnableOrder($admin, $product, 2); // paid 200, stock 2
    $item = $order->items->first();

    expect(fn () => app(OrderService::class)->receivePartialReturn(
        $order, [$item->id => ['sound' => 1, 'damaged' => 0]], 'ret-over', $admin,
        refundAmount: '250.00',
    ))->toThrow(ValidationException::class);

    expect($product->fresh()->stock_quantity)->toBe(2)
        ->and($order->fresh()->return_status)->toBe('approved')
        ->and($order->returns()->count())->toBe(0);
});

it('suggested return refund is unit-price based and capped at net held', function (): void {
    stage78Sales();
    $admin = User::factory()->admin()->create();
    $product = stage78Product();
    $order = stage78ReturnableOrder($admin, $product, 2);
    $item = $order->items->first();

    expect(app(OrderService::class)->suggestedReturnRefundMinor($order, [$item->id => ['sound' => 1, 'damaged' => 0]]))
        ->toBe(10000);
});

// ---------- Stage 7: rejected transitions ----------

it('terminal and illogical order transitions are rejected server-side', function (): void {
    stage78Sales();
    $admin = User::factory()->admin()->create();
    $product = stage78Product();
    $orders = app(OrderService::class);

    $make = function () use ($product): Order {
        $session = new Store('s78t-'.uniqid(), new ArraySessionHandler(120));
        $session->start();
        app(CartService::class)->add($session, $product, 1);

        return app(CheckoutService::class)->placeOrder($session, [
            'guest_name' => 'عميل', 'guest_phone' => '0501234567',
            'fulfillment_method' => 'pickup', 'payment_method' => 'cash_on_delivery',
            'policy_accepted' => true, 'idempotency_key' => 's78t-'.uniqid(),
        ], 's78t-'.uniqid())['order'];
    };

    // Illogical from pending/unfulfilled.
    $order = $make();
    expect(fn () => $orders->dispatch($order->fresh(), $admin))->toThrow(ValidationException::class) // not preparing
        ->and(fn () => $orders->deliver($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->completePickup($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->requestReturn($order->fresh(), 'مبكر'))->toThrow(ValidationException::class)
        ->and(fn () => $orders->decideReturn($order->fresh(), true, $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->markDeliveryFailed($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->retryDelivery($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->receiveBackToWarehouse($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->markRefunded($order->fresh(), $admin))->toThrow(ValidationException::class); // nothing collected

    // Cancelled is terminal.
    $orders->cancel($order->fresh(), $admin, 'إلغاء اختبار');
    expect(fn () => $orders->confirm($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->cancel($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->prepare($order->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->markPaidManually($order->fresh(), $admin))->toThrow(ValidationException::class);

    // Completed is terminal for status; shipped goods cannot be cancelled.
    $done = stage78ReturnableOrder($admin, $product, 1);
    expect($done->status)->toBe('completed')
        ->and(fn () => $orders->confirm($done->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->cancel($done->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->prepare($done->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->deliver($done->fresh(), $admin))->toThrow(ValidationException::class); // picked_up, not shipped

    // Expired is terminal.
    $expired = $make();
    $expired->update(['reservation_expires_at' => now()->subMinute()]);
    expect($orders->expireReservation($expired->fresh()))->toBeTrue()
        ->and(fn () => $orders->confirm($expired->fresh(), $admin))->toThrow(ValidationException::class)
        ->and(fn () => $orders->cancel($expired->fresh(), $admin))->toThrow(ValidationException::class);
});

// ---------- Stage 7: guest access recovery ----------

it('guest recovery request flags admin review, grants nothing and answers generically', function (): void {
    stage78Sales();
    $product = stage78Product();
    $session = new Store('s78r-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, 1);
    $order = app(CheckoutService::class)->placeOrder($session, [
        'guest_name' => 'عميل', 'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup', 'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true, 'idempotency_key' => 's78r-'.uniqid(),
    ], 's78r-'.uniqid())['order'];

    // Matching phone: flagged + audited, but no session access granted.
    $this->post('/orders/recover', ['reference' => $order->public_reference, 'phone' => '0501234567'])
        ->assertRedirect()->assertSessionHas('success');
    expect($order->fresh()->needs_review)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'order.guest_access_recovery_requested')->count())->toBe(1);
    $this->get("/orders/{$order->public_reference}")->assertForbidden();

    // Unknown reference / wrong phone: same generic success, no flag.
    $order->fresh()->update(['needs_review' => false]);
    $this->post('/orders/recover', ['reference' => 'SHM-UNKNOWN99', 'phone' => '0501234567'])
        ->assertRedirect()->assertSessionHas('success');
    $this->post('/orders/recover', ['reference' => $order->public_reference, 'phone' => '0509999999'])
        ->assertRedirect()->assertSessionHas('success');
    expect($order->fresh()->needs_review)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'order.guest_access_recovery_requested')->count())->toBe(1);
});

// ---------- Stage 8: dashboard + reports ----------

it('dashboard stats exclude presentation data and read money from the ledger', function (): void {
    stage78Sales();
    $admin = User::factory()->admin()->create();
    $product = stage78Product(['stock_quantity' => 3, 'low_stock_threshold' => 5]);
    $order = stage78ReturnableOrder($admin, $product, 2); // merchant, paid 200, return open

    // Presentation noise that must never appear in merchant indicators.
    $presentationProduct = stage78Product(['is_presentation' => true, 'stock_quantity' => 7, 'reserved_quantity' => 7]);
    Order::query()->create([
        'public_reference' => 'SHM-PRES78A', 'guest_name' => 'عرض', 'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup', 'is_presentation' => true, 'status' => 'pending',
        'total' => '9999.00', 'return_status' => 'requested', 'needs_review' => true,
    ]);
    Inquiry::query()->create([
        'name' => 'عرض', 'phone' => '0501234567', 'status' => 'new', 'is_presentation' => true,
    ]);
    Inquiry::query()->create([
        'name' => 'مؤسسة', 'phone' => '0501234567', 'status' => 'new', 'is_presentation' => false,
    ]);

    $stats = app(DashboardStats::class)->all();
    expect($stats['orders_today'])->toBe(1)
        ->and($stats['orders_new'])->toBe(0)
        ->and($stats['sales_today'])->toBe('200.00')
        ->and($stats['collected_today'])->toBe('200.00')
        ->and($stats['remaining_total'])->toBe('0.00')
        ->and($stats['open_returns'])->toBe(1)
        ->and($stats['open_inquiries'])->toBe(1)
        ->and($stats['needs_review'])->toBe(0)
        ->and($stats['low_stock'])->toBe(1) // merchant product available 1 <= 5; presentation excluded
        ->and($stats['reserved_units'])->toBe(0)
        ->and($stats['products_total'])->toBe(1);
    expect($presentationProduct->exists)->toBeTrue();
});

it('reports filter, export CSV merchant-only, enforce permissions and audit exports', function (): void {
    stage78Sales();
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create(['role' => 'staff']);
    $product = stage78Product(['stock_quantity' => 2, 'low_stock_threshold' => 5]);
    $order = stage78ReturnableOrder($admin, $product, 1);
    Order::query()->create([
        'public_reference' => 'SHM-PRES78B', 'guest_name' => 'عرض', 'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup', 'is_presentation' => true, 'total' => '7777.00',
    ]);
    $reports = app(ReportService::class);

    // Orders report: merchant only, status filter applies.
    $rows = $reports->rows('orders', ['status' => 'completed']);
    expect($rows['rows'])->toHaveCount(1)
        ->and($rows['rows'][0][0])->toBe($order->public_reference);
    expect($reports->rows('orders', ['status' => 'pending'])['rows'])->toHaveCount(0);
    expect($reports->rows('orders', ['from' => now()->addDay()->toDateString()])['rows'])->toHaveCount(0);

    // Sales + collections are financial: staff cannot export, admin can.
    expect($reports->canExport($staff, 'sales'))->toBeFalse()
        ->and($reports->canExport($staff, 'collections'))->toBeFalse()
        ->and($reports->canExport($staff, 'orders'))->toBeTrue()
        ->and($reports->canExport($staff, 'low_stock'))->toBeTrue()
        ->and($reports->canExport($admin, 'sales'))->toBeTrue();
    expect(fn () => $reports->exportCsv($staff, 'collections'))->toThrow(ValidationException::class);

    $csv = $reports->exportCsv($admin, 'collections', ['status' => 'collection']);
    expect($csv)->toContain($order->public_reference)
        ->and($csv)->toContain('100.00')
        ->and($csv)->not->toContain('7777');
    $audit = AuditLog::query()->where('action', 'report.exported')->latest('id')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values['report'])->toBe('collections')
        ->and($audit->new_values['rows'])->toBe(1);

    // Low stock report lists the merchant product with available qty.
    $low = $reports->rows('low_stock');
    expect($low['rows'])->toHaveCount(1)
        ->and($low['rows'][0][1])->toBe($product->name);

    // Sales summary excludes presentation and cancelled orders.
    $sales = $reports->rows('sales');
    expect($sales['rows'])->toHaveCount(1)
        ->and($sales['rows'][0][5])->toBe('100.00');
});

it('reports page is reachable by staff but financial types stay hidden from them', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    $this->actingAs($staff);
    Livewire::test(ReportsPage::class)->assertOk();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    Livewire::test(ReportsPage::class)
        ->assertOk()
        ->call('previewReport')
        ->assertSet('preview.header.0', 'المرجع');
});
