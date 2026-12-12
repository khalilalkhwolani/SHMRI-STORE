<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\DeliveryZones\DeliveryZoneResource;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\DeliveryZone;
use App\Services\DashboardStats;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;

/**
 * Operational alerts derived from current merchant data only (see
 * DashboardStats::alerts). An alert shows only while its cause exists
 * and links to the records behind it; delivery-zone alerts are
 * owner/admin only, matching DeliveryZonePolicy.
 */
class OperationalAlertsWidget extends BaseWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 2;

    protected ?string $heading = 'تنبيهات تشغيلية';

    protected ?string $description = 'مشتقة من بيانات المؤسسة الحالية فقط، وتختفي تلقائيًا عند معالجة سببها.';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasAnyRole(['owner', 'admin', 'staff']);
    }

    protected function getStats(): array
    {
        $orders = OrderResource::getUrl('index');
        $merchant = 'tableFilters[is_presentation][value]=0';

        $links = [
            'stale_pending' => $orders.'?tableFilters[status][value]=pending&'.$merchant,
            'needs_review' => $orders.'?'.$merchant,
            'delivery_attention' => $orders.'?tableFilters[fulfillment_status][value]=delivery_failed&'.$merchant,
            'reservation_expiring' => $orders.'?tableFilters[status][value]=pending&'.$merchant,
            'out_of_stock_published' => ProductResource::getUrl('index'),
            'stale_inquiries' => InquiryResource::getUrl('index').'?tableFilters[status][value]=new',
            'zones_without_fee' => DeliveryZoneResource::getUrl('index'),
        ];

        $icons = [
            'stale_pending' => 'heroicon-o-clock',
            'needs_review' => 'heroicon-o-eye',
            'delivery_attention' => 'heroicon-o-truck',
            'reservation_expiring' => 'heroicon-o-lock-open',
            'out_of_stock_published' => 'heroicon-o-cube',
            'stale_inquiries' => 'heroicon-o-chat-bubble-left-right',
            'zones_without_fee' => 'heroicon-o-map-pin',
        ];

        $stats = [];

        foreach (app(DashboardStats::class)->alerts() as $alert) {
            if ($alert['count'] <= 0) {
                continue;
            }
            if ($alert['key'] === 'zones_without_fee'
                && ! Gate::forUser(auth()->user())->allows('viewAny', DeliveryZone::class)) {
                continue;
            }

            $stats[] = Stat::make($alert['label'], $alert['count'])
                ->description($alert['description'])
                ->icon($icons[$alert['key']] ?? 'heroicon-o-exclamation-triangle')
                ->color($alert['severity'])
                ->url($links[$alert['key']] ?? null);
        }

        if ($stats === []) {
            $stats[] = Stat::make('لا تنبيهات تشغيلية الآن', 0)
                ->description('لا طلبات متأخرة التأكيد، ولا توصيل فاشل بانتظار قرار، ولا منتجات منشورة نافدة، ولا مناطق معلنة بلا رسوم معتمدة.')
                ->icon('heroicon-o-check-circle')
                ->color('success');
        }

        return $stats;
    }
}
