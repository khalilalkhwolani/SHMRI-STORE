<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Simple operational reports with CSV export. Merchant data only —
 * presentation records are excluded from every report. Permissions
 * follow the existing matrix: operational lists (orders, low stock)
 * are visible to owner/admin/staff; money reports (sales summary,
 * collection ledger) are owner/admin only, like sensitive order
 * transitions and the audit log. Every export is audit-logged with
 * report type, filters and row count (never the exported data).
 */
class ReportService
{
    /** @var array<string, string> */
    public const TYPES = [
        'orders' => 'الطلبات',
        'sales' => 'ملخص المبيعات اليومي',
        'collections' => 'سجل التحصيل والاسترداد',
        'low_stock' => 'المخزون المنخفض',
    ];

    /** Report types restricted to owner/admin (money data). */
    public const FINANCIAL_TYPES = ['sales', 'collections'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function canExport(?User $user, string $type): bool
    {
        if ($user === null || ! array_key_exists($type, self::TYPES)) {
            return false;
        }

        return in_array($type, self::FINANCIAL_TYPES, true)
            ? $user->hasAnyRole(['owner', 'admin'])
            : $user->hasAnyRole(User::ROLES);
    }

    /**
     * Build the report rows (header + data) for the given filters.
     *
     * @param  array{from?: ?string, to?: ?string, status?: ?string}  $filters
     * @return array{header: list<string>, rows: list<list<string|int>>}
     */
    public function rows(string $type, array $filters = []): array
    {
        return match ($type) {
            'orders' => $this->orderRows($filters),
            'sales' => $this->salesRows($filters),
            'collections' => $this->collectionRows($filters),
            'low_stock' => $this->lowStockRows(),
            default => throw ValidationException::withMessages(['report' => 'نوع تقرير غير معروف.']),
        };
    }

    /**
     * Export CSV (UTF-8 BOM for Excel Arabic) and audit the export.
     *
     * @param  array{from?: ?string, to?: ?string, status?: ?string}  $filters
     */
    public function exportCsv(User $actor, string $type, array $filters = []): string
    {
        if (! $this->canExport($actor, $type)) {
            throw ValidationException::withMessages([
                'report' => 'لا صلاحية لتصدير هذا التقرير لدورك الحالي.',
            ]);
        }
        $report = $this->rows($type, $filters);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $report['header']);
        foreach ($report['rows'] as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        $this->audit->log('report.exported', null, null, [
            'report' => $type,
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
            'rows' => count($report['rows']),
        ], $actor);

        return $csv;
    }

    /**
     * @param  array{from?: ?string, to?: ?string, status?: ?string}  $filters
     * @return array{header: list<string>, rows: list<list<string|int>>}
     */
    private function orderRows(array $filters): array
    {
        $query = Order::query()->merchant()->with('paymentRecords')->orderBy('created_at');
        $this->applyDateRange($query, 'created_at', $filters);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $rows = $query->get()->map(fn (Order $order): array => [
            $order->public_reference,
            $order->created_at?->format('Y-m-d H:i') ?? '',
            $order->guest_name,
            $order->guest_phone,
            Order::STATUS_LABELS[$order->status] ?? $order->status,
            $order->paymentLabel(),
            Order::FULFILLMENT_LABELS[$order->fulfillment_status] ?? $order->fulfillment_status,
            Order::RETURN_LABELS[$order->return_status] ?? $order->return_status,
            $order->fulfillment_method === 'delivery' ? 'توصيل' : 'استلام من المتجر',
            (string) $order->total,
            Money::toDecimal($order->collectedMinor()),
            Money::toDecimal($order->refundedMinor()),
            Money::toDecimal($order->remainingMinor()),
        ])->all();

        return [
            'header' => ['المرجع', 'التاريخ', 'العميل', 'الجوال', 'حالة الطلب', 'حالة الدفع', 'حالة التنفيذ', 'حالة الاسترجاع', 'طريقة الاستلام', 'الإجمالي (ر.س)', 'المحصّل (ر.س)', 'المسترد (ر.س)', 'المتبقي (ر.س)'],
            'rows' => $rows,
        ];
    }

    /**
     * Daily sales summary: order count + totals per day, cancelled /
     * expired orders excluded from sales (they never became sales).
     *
     * @param  array{from?: ?string, to?: ?string, status?: ?string}  $filters
     * @return array{header: list<string>, rows: list<list<string|int>>}
     */
    private function salesRows(array $filters): array
    {
        $query = Order::query()->merchant()
            ->whereNotIn('status', ['cancelled', 'expired']);
        $this->applyDateRange($query, 'created_at', $filters);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $rows = $query
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS orders_count, COALESCE(SUM(subtotal),0) AS subtotal, COALESCE(SUM(shipping_fee),0) AS shipping, COALESCE(SUM(tax_amount),0) AS tax, COALESCE(SUM(total),0) AS total')
            ->groupBy('day')->orderBy('day')->get()
            ->map(fn ($row): array => [
                (string) $row->day,
                (int) $row->orders_count,
                number_format((float) $row->subtotal, 2, '.', ''),
                number_format((float) $row->shipping, 2, '.', ''),
                number_format((float) $row->tax, 2, '.', ''),
                number_format((float) $row->total, 2, '.', ''),
            ])->all();

        return [
            'header' => ['اليوم', 'عدد الطلبات', 'مجموع المنتجات (ر.س)', 'رسوم التوصيل (ر.س)', 'الضريبة (ر.س)', 'الإجمالي (ر.س)'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array{from?: ?string, to?: ?string, status?: ?string}  $filters
     * @return array{header: list<string>, rows: list<list<string|int>>}
     */
    private function collectionRows(array $filters): array
    {
        $query = OrderPaymentRecord::query()
            ->whereHas('order', fn ($q) => $q->where('is_presentation', false))
            ->with(['order:id,public_reference', 'user:id,name'])
            ->orderBy('recorded_at');
        $this->applyDateRange($query, 'recorded_at', $filters);
        if (! empty($filters['status'])) {
            $query->where('type', $filters['status']);
        }

        $rows = $query->get()->map(fn (OrderPaymentRecord $record): array => [
            $record->recorded_at?->format('Y-m-d H:i') ?? '',
            $record->order?->public_reference ?? '',
            OrderPaymentRecord::TYPE_LABELS[$record->type] ?? $record->type,
            (string) $record->amount,
            $record->methodLabel(),
            $record->reference ?? '',
            $record->user?->name ?? 'النظام/مزود الدفع',
            $record->note ?? '',
        ])->all();

        return [
            'header' => ['التاريخ', 'مرجع الطلب', 'النوع', 'المبلغ (ر.س)', 'الطريقة', 'المرجع', 'المسجِّل', 'ملاحظة'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{header: list<string>, rows: list<list<string|int>>}
     */
    private function lowStockRows(): array
    {
        $rows = Product::query()->merchant()
            ->where('stock_tracked', true)
            ->whereRaw('(stock_quantity - reserved_quantity) <= low_stock_threshold')
            ->orderByRaw('(stock_quantity - reserved_quantity) ASC')
            ->get()
            ->map(fn (Product $product): array => [
                $product->sku,
                $product->name,
                $product->unit_label,
                $product->stock_quantity,
                $product->reserved_quantity,
                $product->availableQuantity(),
                $product->low_stock_threshold,
            ])->all();

        return [
            'header' => ['رمز المنتج', 'المنتج', 'وحدة البيع', 'المخزون الفعلي', 'المحجوز', 'المتاح', 'حد التنبيه'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array{from?: ?string, to?: ?string}  $filters
     */
    private function applyDateRange(mixed $query, string $column, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->where($column, '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (! empty($filters['to'])) {
            $query->where($column, '<=', Carbon::parse($filters['to'])->endOfDay());
        }
    }
}
