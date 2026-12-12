<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Operational dashboard indicators, merchant data only: every query
 * excludes presentation records (`is_presentation = true`), so demo /
 * presentation orders, products and inquiries can never inflate the
 * numbers the merchant acts on. Money comes from the collection ledger,
 * never from status flags. "Today" is the store timezone day.
 */
class DashboardStats
{
    /**
     * @return array<string, int|string>
     */
    public function all(): array
    {
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $merchantOrders = fn () => Order::query()->merchant();

        $salesTodayMinor = (int) round(100 * (float) $merchantOrders()
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->whereNotIn('status', ['cancelled', 'expired'])
            ->sum('total'));

        $collectedTodayMinor = $this->ledgerSumMinor('collection', $todayStart, $todayEnd);
        $refundedTodayMinor = $this->ledgerSumMinor('refund', $todayStart, $todayEnd);

        return [
            'orders_today' => $merchantOrders()->whereBetween('created_at', [$todayStart, $todayEnd])->count(),
            'orders_new' => $merchantOrders()->where('status', 'pending')->count(),
            'needs_preparation' => $merchantOrders()
                ->whereIn('status', ['pending', 'confirmed'])
                ->whereIn('fulfillment_status', ['unfulfilled', 'preparing'])->count(),
            'needs_delivery' => $merchantOrders()
                ->whereIn('fulfillment_status', ['shipped', 'delivery_failed', 'refused'])->count(),
            'needs_review' => $merchantOrders()->where('needs_review', true)
                ->whereNotIn('status', ['cancelled', 'expired'])->count(),
            'sales_today' => Money::toDecimal($salesTodayMinor),
            'collected_today' => Money::toDecimal($collectedTodayMinor),
            'refunded_today' => Money::toDecimal($refundedTodayMinor),
            'remaining_total' => Money::toDecimal($this->remainingTotalMinor()),
            'refund_pending' => $merchantOrders()->where('payment_status', 'refund_pending')->count(),
            'low_stock' => Product::query()->merchant()
                ->where('stock_tracked', true)
                ->whereRaw('(stock_quantity - reserved_quantity) <= low_stock_threshold')
                ->count(),
            'active_reservations' => $merchantOrders()->where('reservation_status', 'active')->count(),
            'reserved_units' => (int) Product::query()->merchant()->sum('reserved_quantity'),
            'open_returns' => $merchantOrders()
                ->whereIn('return_status', ['requested', 'approved', 'partially_received'])->count(),
            'open_inquiries' => Inquiry::query()->where('is_presentation', false)
                ->whereIn('status', ['new', 'in_progress'])->count(),
            'products_total' => Product::query()->merchant()->count(),
            'products_published' => Product::query()->merchant()->where('status', 'published')->count(),
        ];
    }

    private function ledgerSumMinor(string $type, mixed $from, mixed $to): int
    {
        $sum = OrderPaymentRecord::query()
            ->where('type', $type)
            ->whereBetween('recorded_at', [$from, $to])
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
