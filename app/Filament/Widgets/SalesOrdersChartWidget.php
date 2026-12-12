<?php

namespace App\Filament\Widgets;

use App\Services\DashboardStats;
use Filament\Widgets\ChartWidget;

/**
 * Sales and order movement over time (official Filament ChartWidget,
 * no extra library), merchant data only.
 *
 * Sales = order totals by creation date, cancelled/expired excluded,
 * refunds not deducted — the same definition as the headline
 * indicator, and separate from collection. The order count includes
 * every merchant order created in the bucket. Money series is
 * owner/admin only (like the money reports); staff see order counts.
 */
class SalesOrdersChartWidget extends ChartWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'حركة المبيعات والطلبات';

    protected ?string $description = 'المبيعات إجماليات طلبات المؤسسة غير الملغية والمنتهية بتاريخ إنشائها (لا تشمل التحصيل ولا تُخصم منها المستردات)؛ عدد الطلبات يشمل كل طلبات المؤسسة المنشأة في الفترة.';

    protected ?string $emptyStateHeading = 'لا طلبات مؤسسة في هذه الفترة';

    protected ?string $emptyStateDescription = 'ستظهر الحركة هنا عند إنشاء أول طلب مؤسسة في الفترة المختارة؛ بيانات العرض لا تظهر أبدًا.';

    public ?string $filter = '7';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasAnyRole(['owner', 'admin', 'staff']);
    }

    protected function getFilters(): ?array
    {
        return [
            'today' => 'اليوم (بالساعة)',
            '7' => 'آخر ٧ أيام',
            '30' => 'آخر ٣٠ يومًا',
        ];
    }

    protected function getData(): array
    {
        $trend = app(DashboardStats::class)->trend($this->filter ?? '7');
        $canSeeMoney = auth()->user()?->hasAnyRole(['owner', 'admin']) ?? false;

        $datasets = [];

        if ($canSeeMoney) {
            $datasets[] = [
                'label' => 'المبيعات (ر.س)',
                'data' => $trend['sales'],
                'backgroundColor' => 'rgba(0, 102, 56, 0.55)',
                'borderColor' => '#006638',
                'yAxisID' => 'y',
            ];
        }

        $datasets[] = [
            'label' => 'عدد الطلبات',
            'data' => $trend['orders'],
            'type' => 'line',
            'borderColor' => '#b45309',
            'backgroundColor' => '#b45309',
            'tension' => 0.3,
            'yAxisID' => $canSeeMoney ? 'y1' : 'y',
        ];

        return [
            'datasets' => $datasets,
            'labels' => $trend['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        $canSeeMoney = auth()->user()?->hasAnyRole(['owner', 'admin']) ?? false;

        $scales = [
            'y' => [
                'beginAtZero' => true,
                'title' => ['display' => true, 'text' => $canSeeMoney ? 'المبيعات (ر.س)' : 'عدد الطلبات'],
            ],
        ];

        if ($canSeeMoney) {
            $scales['y1'] = [
                'beginAtZero' => true,
                'position' => 'left',
                'grid' => ['drawOnChartArea' => false],
                'title' => ['display' => true, 'text' => 'عدد الطلبات'],
                'ticks' => ['precision' => 0],
            ];
        }

        return ['scales' => $scales];
    }
}
