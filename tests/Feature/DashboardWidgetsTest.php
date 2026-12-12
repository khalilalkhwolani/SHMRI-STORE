<?php

use App\Filament\Widgets\LatestOrdersWidget;
use App\Filament\Widgets\OperationalAlertsWidget;
use App\Filament\Widgets\QuickActionsWidget;
use App\Filament\Widgets\SalesOrdersChartWidget;
use App\Filament\Widgets\StoreOverviewWidget;
use App\Models\DeliveryZone;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\Product;
use App\Models\User;
use App\Services\DashboardStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function dashOrder(array $attributes = [], ?DateTimeInterface $createdAt = null): Order
{
    $order = new Order(array_merge([
        'public_reference' => 'SHM-DASH-'.uniqid(),
        'guest_name' => 'عميل مؤسسة',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'status' => 'confirmed',
        'total' => '100.00',
    ], $attributes));
    if ($createdAt !== null) {
        $order->created_at = $createdAt;
        $order->updated_at = $createdAt;
    }
    $order->save();

    return $order;
}

function dashLedger(Order $order, string $type, string $amount, ?DateTimeInterface $recordedAt = null): void
{
    OrderPaymentRecord::query()->create([
        'order_id' => $order->id,
        'type' => $type,
        'method' => 'cash',
        'amount' => $amount,
        'recorded_at' => $recordedAt ?? now(),
    ]);
}

it('separates sales, collection and refunds and excludes presentation and cancelled orders', function (): void {
    // Merchant sale 500 today, collected 500, refunded 120 today.
    $sale = dashOrder(['total' => '500.00', 'status' => 'completed']);
    dashLedger($sale, 'collection', '500.00');
    dashLedger($sale, 'refund', '120.00');
    // Older merchant sale 300, partially collected 100 yesterday.
    $older = dashOrder(['total' => '300.00'], now()->subDays(5));
    dashLedger($older, 'collection', '100.00', now()->subDay());
    // Cancelled and presentation orders must not count as sales.
    dashOrder(['total' => '900.00', 'status' => 'cancelled']);
    dashOrder(['total' => '700.00', 'status' => 'expired']);
    $presentation = dashOrder(['total' => '9999.00', 'is_presentation' => true]);
    dashLedger($presentation, 'collection', '9999.00');

    $stats = app(DashboardStats::class)->all();

    // Sales are order totals only: refunds are not deducted (500+300).
    expect($stats['sales_total'])->toBe('800.00')
        ->and($stats['sales_today'])->toBe('500.00')
        // Collection/refunds come from the ledger by recorded date.
        ->and($stats['collected_today'])->toBe('500.00')
        ->and($stats['collected_total'])->toBe('600.00')
        ->and($stats['refunded_today'])->toBe('120.00')
        ->and($stats['refunded_total'])->toBe('120.00')
        // Remaining: sale order 500-(500-120)=120, older 300-100=200.
        ->and($stats['remaining_total'])->toBe('320.00');
});

it('counts action-required orders once even with several reasons', function (): void {
    dashOrder(['status' => 'pending', 'needs_review' => true, 'payment_status' => 'refund_pending']);
    dashOrder(['status' => 'confirmed', 'fulfillment_status' => 'delivery_failed']);
    dashOrder(['status' => 'completed', 'return_status' => 'requested']);
    dashOrder(['status' => 'completed']); // nothing to do
    dashOrder(['status' => 'pending', 'is_presentation' => true]); // presentation excluded

    $stats = app(DashboardStats::class)->all();

    expect($stats['action_required'])->toBe(3)
        ->and($stats['orders_new'])->toBe(1)
        ->and($stats['needs_review'])->toBe(1)
        ->and($stats['open_returns'])->toBe(1);
});

it('builds sales and order trends per period from merchant orders only', function (): void {
    dashOrder(['total' => '200.00']); // today
    dashOrder(['total' => '50.00', 'status' => 'cancelled']); // today: order counts, sale does not
    dashOrder(['total' => '300.00'], now()->subDays(3));
    dashOrder(['total' => '400.00'], now()->subDays(10));
    dashOrder(['total' => '9999.00', 'is_presentation' => true]); // excluded everywhere

    $stats = app(DashboardStats::class);

    $week = $stats->trend('7');
    expect($week['labels'])->toHaveCount(7)
        ->and(array_sum($week['sales']))->toBe(500.0)
        ->and(array_sum($week['orders']))->toBe(3)
        ->and($week['sales'][6])->toBe(200.0)
        ->and($week['orders'][6])->toBe(2)
        ->and($week['sales'][3])->toBe(300.0);

    $month = $stats->trend('30');
    expect($month['labels'])->toHaveCount(30)
        ->and(array_sum($month['sales']))->toBe(900.0)
        ->and(array_sum($month['orders']))->toBe(4);

    $today = $stats->trend('today');
    expect($today['labels'])->toHaveCount(24)
        ->and(array_sum($today['sales']))->toBe(200.0)
        ->and(array_sum($today['orders']))->toBe(2);
});

it('derives operational alerts from merchant data only', function (): void {
    dashOrder(['status' => 'pending'], now()->subDays(2)); // stale pending
    dashOrder(['status' => 'pending']); // fresh: not stale
    dashOrder(['status' => 'pending', 'is_presentation' => true], now()->subDays(3)); // excluded
    dashOrder(['fulfillment_status' => 'refused']);
    Product::factory()->create(['stock_quantity' => 0, 'status' => 'published']); // out of stock
    Product::factory()->create(['stock_quantity' => 0, 'status' => 'published', 'is_presentation' => true]);
    Inquiry::query()->create(['name' => 'مؤسسة', 'phone' => '0501234567', 'status' => 'new'])
        ->forceFill(['created_at' => now()->subDays(3)])->save();
    DeliveryZone::query()->create(['name' => 'منطقة اختبار', 'fee' => null, 'is_active' => true]);
    DeliveryZone::query()->create(['name' => 'منطقة برسوم', 'fee' => '25.00', 'is_active' => true]);

    $alerts = collect(app(DashboardStats::class)->alerts())->keyBy('key');

    expect($alerts['stale_pending']['count'])->toBe(1)
        ->and($alerts['delivery_attention']['count'])->toBe(1)
        ->and($alerts['out_of_stock_published']['count'])->toBe(1)
        ->and($alerts['stale_inquiries']['count'])->toBe(1)
        ->and($alerts['zones_without_fee']['count'])->toBe(1)
        ->and($alerts['needs_review']['count'])->toBe(0);
});

it('shows money indicators and money quick actions to owner/admin only', function (): void {
    dashOrder(['total' => '500.00']);

    $staff = User::factory()->create(['role' => 'staff']);
    $this->actingAs($staff);
    Livewire::test(StoreOverviewWidget::class)
        ->assertOk()
        ->assertSee('طلبات جديدة بانتظار التأكيد')
        ->assertDontSee('إجمالي المبيعات');
    Livewire::test(QuickActionsWidget::class)
        ->assertOk()
        ->assertSee('منتج جديد')
        ->assertSee('الطلبات')
        ->assertDontSee('مناطق التوصيل')
        ->assertDontSee('إعدادات المتجر');

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    Livewire::test(StoreOverviewWidget::class)
        ->assertOk()
        ->assertSee('إجمالي المبيعات')
        ->assertSee('محصّل اليوم')
        ->assertSee('مسترد اليوم');
    Livewire::test(QuickActionsWidget::class)
        ->assertOk()
        ->assertSee('مناطق التوصيل')
        ->assertSee('إعدادات المتجر');
});

it('hides the sales series from staff in the chart but keeps order counts', function (): void {
    dashOrder(['total' => '500.00']);

    $chartData = function (): array {
        $component = Livewire::test(SalesOrdersChartWidget::class)->instance();
        $method = new ReflectionMethod($component, 'getData');

        return $method->invoke($component);
    };

    $this->actingAs(User::factory()->create(['role' => 'staff']));
    $staffData = $chartData();
    expect(array_column($staffData['datasets'], 'label'))->toBe(['عدد الطلبات']);

    $this->actingAs(User::factory()->admin()->create());
    $adminData = $chartData();
    expect(array_column($adminData['datasets'], 'label'))->toBe(['المبيعات (ر.س)', 'عدد الطلبات'])
        ->and(array_sum($adminData['datasets'][0]['data']))->toBe(500.0);
});

it('lists latest merchant orders and alerts, never presentation orders', function (): void {
    $merchant = dashOrder(['public_reference' => 'SHM-MERCHANT-1']);
    dashOrder(['public_reference' => 'SHM-PRES-DASH', 'is_presentation' => true]);
    dashOrder(['status' => 'pending'], now()->subDays(2));

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(LatestOrdersWidget::class)
        ->assertOk()
        ->assertSee('SHM-MERCHANT-1')
        ->assertDontSee('SHM-PRES-DASH');

    Livewire::test(OperationalAlertsWidget::class)
        ->assertOk()
        ->assertSee('طلبات بانتظار التأكيد منذ أكثر من ٢٤ ساعة');

    expect($merchant->exists)->toBeTrue();
});

it('renders the registered overview widget on the dashboard page', function (): void {
    dashOrder(['total' => '500.00']);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee('مؤشرات المؤسسة')
        ->assertSee('إجمالي المبيعات');
});
