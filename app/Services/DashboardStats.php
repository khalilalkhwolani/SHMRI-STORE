<?php

namespace App\Services;

use App\Models\DeliveryZone;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\Product;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Operational dashboard indicators, merchant data only: every query
 * excludes presentation records (`is_presentation = true`), so demo /
 * presentation orders, products and inquiries can never inflate the
 * numbers the merchant acts on.
 *
 * Money is deliberately kept in three separate concepts, never blended:
 *  - Sales: sum of order totals (non-cancelled, non-expired) by the
 *    order creation date. Refunds are NOT deducted from sales.
 *  - Collected / refunded: sums from the collection ledger
 *    (`order_payment_records`) by `recorded_at`, each type on its own.
 *  - Remaining: per live order, GREATEST(total − net collected, 0),
 *    computed from the ledger, never from status flags.
 *
 * "Today" is the store timezone day (app timezone, Asia/Riyadh).
 */
class DashboardStats
{
    /** Order statuses that never count as sales. */
    private const NON_SALES_STATUSES = ['cancelled', 'expired'];

    /** Return statuses that still need merchant handling. */
    private const OPEN_RETURN_STATUSES = ['requested', 'approved', 'partially_received'];

    /**
     * @return array<string, int|string>
     */
    public function all(): array
    {
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $merchantOrders = fn () => Order::query()->merchant();

        return [
            // --- Sales (order totals, refunds not deducted) ---
            'sales_total' => Money::toDecimal($this->salesMinor()),
            'sales_today' => Money::toDecimal($this->salesMinor($todayStart, $todayEnd)),
            // --- Collection ledger (separate from sales) ---
            'collected_today' => Money::toDecimal($this->ledgerSumMinor('collection', $todayStart, $todayEnd)),
            'collected_total' => Money::toDecimal($this->ledgerSumMinor('collection')),
            'refunded_today' => Money::toDecimal($this->ledgerSumMinor('refund', $todayStart, $todayEnd)),
            'refunded_total' => Money::toDecimal($this->ledgerSumMinor('refund')),
            'remaining_total' => Money::toDecimal($this->remainingTotalMinor()),
            'refund_pending' => $merchantOrders()->where('payment_status', 'refund_pending')->count(),
            // --- Orders needing action / flow ---
            'action_required' => $this->actionRequiredCount(),
            'orders_today' => $merchantOrders()->whereBetween('created_at', [$todayStart, $todayEnd])->count(),
            'orders_new' => $merchantOrders()->where('status', 'pending')->count(),
            'needs_preparation' => $merchantOrders()
                ->whereIn('status', ['pending', 'confirmed'])
                ->whereIn('fulfillment_status', ['unfulfilled', 'preparing'])->count(),
            'needs_delivery' => $merchantOrders()
                ->whereIn('fulfillment_status', ['shipped', 'delivery_failed', 'refused'])->count(),
            'needs_review' => $merchantOrders()->where('needs_review', true)
                ->whereNotIn('status', self::NON_SALES_STATUSES)->count(),
            'open_returns' => $merchantOrders()
                ->whereIn('return_status', self::OPEN_RETURN_STATUSES)->count(),
            // --- Stock / reservations ---
            'low_stock' => Product::query()->merchant()
                ->where('stock_tracked', true)
                ->whereRaw('(stock_quantity - reserved_quantity) <= low_stock_threshold')
                ->count(),
            'active_reservations' => $merchantOrders()->where('reservation_status', 'active')->count(),
            'reserved_units' => (int) Product::query()->merchant()->sum('reserved_quantity'),
            // --- Inquiries / catalog ---
            'open_inquiries' => Inquiry::query()->where('is_presentation', false)
                ->whereIn('status', ['new', 'in_progress'])->count(),
            'products_total' => Product::query()->merchant()->count(),
            'products_published' => Product::query()->merchant()->where('status', 'published')->count(),
        ];
    }

    /**
     * Distinct merchant orders that need a merchant decision or handling
     * right now: awaiting confirmation, flagged for administrative
     * review, refund due, failed/refused delivery awaiting a decision,
     * or an open return. An order matching several reasons counts once.
     */
    public function actionRequiredCount(): int
    {
        return Order::query()->merchant()
            ->where(function ($query): void {
                $query->where('status', 'pending')
                    ->orWhere(fn ($q) => $q->where('needs_review', true)
                        ->whereNotIn('status', self::NON_SALES_STATUSES))
                    ->orWhere('payment_status', 'refund_pending')
                    ->orWhereIn('fulfillment_status', ['delivery_failed', 'refused'])
                    ->orWhereIn('return_status', self::OPEN_RETURN_STATUSES);
            })
            ->count();
    }

    /**
     * Sales and order-count movement over time, merchant data only.
     *
     * Periods: `today` = hourly buckets for the store day, `7` / `30` =
     * daily buckets for the last 7 / 30 days including today. Sales use
     * the same definition as the headline indicator (order totals,
     * cancelled/expired excluded, refunds not deducted); the order count
     * includes every merchant order created in the bucket, so a
     * cancelled order still shows as demand that did not convert.
     *
     * @return array{labels: list<string>, sales: list<float>, orders: list<int>}
     */
    public function trend(string $period): array
    {
        $now = CarbonImmutable::now();

        if ($period === 'today') {
            $start = $now->startOfDay();
            $buckets = 24;
            $label = fn (int $i): string => sprintf('%02d:00', $i);
            $bucketOf = fn (CarbonImmutable $at): int => $at->hour;
        } else {
            $days = $period === '30' ? 30 : 7;
            $start = $now->startOfDay()->subDays($days - 1);
            $buckets = $days;
            $label = fn (int $i): string => $start->addDays($i)->format('m-d');
            $bucketOf = fn (CarbonImmutable $at): int => (int) $start->diffInDays($at->startOfDay());
        }

        $salesMinor = array_fill(0, $buckets, 0);
        $orders = array_fill(0, $buckets, 0);

        Order::query()->merchant()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $period === 'today' ? $start->addDay() : $now->endOfDay())
            ->select(['created_at', 'total', 'status'])
            ->each(function (Order $order) use (&$salesMinor, &$orders, $bucketOf, $buckets): void {
                $index = $bucketOf(CarbonImmutable::instance($order->created_at));
                if ($index < 0 || $index >= $buckets) {
                    return;
                }
                $orders[$index]++;
                if (! in_array($order->status, self::NON_SALES_STATUSES, true)) {
                    $salesMinor[$index] += Money::toMinor((string) $order->total);
                }
            });

        return [
            'labels' => array_map($label, range(0, $buckets - 1)),
            // Chart display values only; all money math stays in minor units.
            'sales' => array_map(fn (int $minor): float => $minor / 100, $salesMinor),
            'orders' => $orders,
        ];
    }

    /**
     * Operational alerts derived from current merchant data only. Each
     * alert disappears by itself once its cause is handled; nothing here
     * is estimated or fabricated. Counts may be zero — the widget shows
     * only alerts with a positive count.
     *
     * @return list<array{key: string, label: string, description: string, severity: string, count: int}>
     */
    public function alerts(): array
    {
        $merchantOrders = fn () => Order::query()->merchant();

        return [
            [
                'key' => 'stale_pending',
                'label' => 'طلبات بانتظار التأكيد منذ أكثر من ٢٤ ساعة',
                'description' => 'طلبات مؤسسة ما زالت «بانتظار التأكيد» وتجاوز عمرها يومًا كاملًا؛ أكّدها أو ألغها.',
                'severity' => 'danger',
                'count' => $merchantOrders()->where('status', 'pending')
                    ->where('created_at', '<', now()->subDay())->count(),
            ],
            [
                'key' => 'needs_review',
                'label' => 'طلبات تحتاج مراجعة إدارية',
                'description' => 'دفع متأخر أو زائد أو طلب استعادة وصول ضيف بانتظار قرار إداري.',
                'severity' => 'danger',
                'count' => $merchantOrders()->where('needs_review', true)
                    ->whereNotIn('status', self::NON_SALES_STATUSES)->count(),
            ],
            [
                'key' => 'delivery_attention',
                'label' => 'توصيل فاشل أو مرفوض بانتظار قرار',
                'description' => 'خرجت البضاعة ولم تُسلَّم؛ قرّر إعادة المحاولة أو عودتها للمستودع.',
                'severity' => 'warning',
                'count' => $merchantOrders()
                    ->whereIn('fulfillment_status', ['delivery_failed', 'refused'])->count(),
            ],
            [
                'key' => 'reservation_expiring',
                'label' => 'حجوزات مخزون تنتهي خلال ساعة',
                'description' => 'حجز نشط يقترب انتهاؤه أو تجاوزه ولم يُحسم الطلب بعد.',
                'severity' => 'warning',
                'count' => $merchantOrders()->where('reservation_status', 'active')
                    ->whereNotNull('reservation_expires_at')
                    ->where('reservation_expires_at', '<=', now()->addHour())->count(),
            ],
            [
                'key' => 'out_of_stock_published',
                'label' => 'منتجات منشورة نفد المتاح منها',
                'description' => 'منتجات مؤسسة منشورة ومُتتبَّعة المخزون والمتاح منها صفر أو أقل.',
                'severity' => 'danger',
                'count' => Product::query()->merchant()
                    ->where('status', 'published')
                    ->where('stock_tracked', true)
                    ->whereRaw('(stock_quantity - reserved_quantity) <= 0')
                    ->count(),
            ],
            [
                'key' => 'stale_inquiries',
                'label' => 'استفسارات جديدة منذ أكثر من ٤٨ ساعة',
                'description' => 'استفسارات مؤسسة لم تبدأ متابعتها وتجاوز عمرها يومين.',
                'severity' => 'warning',
                'count' => Inquiry::query()->where('is_presentation', false)
                    ->where('status', 'new')
                    ->where('created_at', '<', now()->subDays(2))->count(),
            ],
            [
                'key' => 'zones_without_fee',
                'label' => 'مناطق توصيل معلنة بلا رسوم معتمدة',
                'description' => 'مناطق نشطة تظهر للعملاء لكن لا يكتمل طلب توصيل إليها حتى تُعتمد رسومها.',
                'severity' => 'warning',
                'count' => DeliveryZone::query()->where('is_active', true)
                    ->whereNull('fee')->count(),
            ],
        ];
    }

    private function salesMinor(mixed $from = null, mixed $to = null): int
    {
        $sum = Order::query()->merchant()
            ->whereNotIn('status', self::NON_SALES_STATUSES)
            ->when($from !== null, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
            ->sum('total');

        return (int) round(100 * (float) $sum);
    }

    private function ledgerSumMinor(string $type, mixed $from = null, mixed $to = null): int
    {
        $sum = OrderPaymentRecord::query()
            ->where('type', $type)
            ->when($from !== null, fn ($q) => $q->whereBetween('recorded_at', [$from, $to]))
            ->whereHas('order', fn ($q) => $q->where('is_presentation', false))
            ->sum('amount');

        return (int) round(100 * (float) $sum);
    }

    /**
     * Sum of per-order remaining balances (live orders only), computed
     * from the ledger: GREATEST(total − net collected, 0) per order.
     */
    private function remainingTotalMinor(): int
    {
        $row = DB::selectOne(
            'SELECT COALESCE(SUM(GREATEST(o.total - COALESCE(l.net, 0), 0)), 0) AS remaining
             FROM orders o
             LEFT JOIN (
                 SELECT order_id,
                        SUM(CASE WHEN type = \'collection\' THEN amount ELSE -amount END) AS net
                 FROM order_payment_records GROUP BY order_id
             ) l ON l.order_id = o.id
             WHERE o.is_presentation = false
               AND o.status NOT IN (\'cancelled\', \'expired\')'
        );

        return (int) round(100 * (float) ($row->remaining ?? 0));
    }
}
