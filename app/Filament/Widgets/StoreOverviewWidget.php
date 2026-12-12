<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Inquiries\InquiryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Services\DashboardStats;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Operational indicators from real merchant data only (presentation
 * records excluded in DashboardStats). Each stat links to the filtered
 * records behind it.
 */
class StoreOverviewWidget extends BaseWidget
{
    protected ?string $heading = 'مؤشرات التشغيل (بيانات المؤسسة فقط)';

    protected function getStats(): array
    {
        $s = app(DashboardStats::class)->all();
        $orders = OrderResource::getUrl('index');
        $merchant = 'tableFilters[is_presentation][value]=0';

        return [
            Stat::make('طلبات اليوم', $s['orders_today'])
                ->description('طلبات مؤسسة أُنشئت اليوم')
                ->url($orders.'?'.$merchant),
            Stat::make('طلبات جديدة بانتظار التأكيد', $s['orders_new'])
                ->description('تحتاج تأكيدًا أو إلغاءً')
                ->color($s['orders_new'] > 0 ? 'warning' : 'success')
                ->url($orders.'?tableFilters[status][value]=pending&'.$merchant),
            Stat::make('تحتاج تجهيزًا', $s['needs_preparation'])
                ->description('قائمة ولم تخرج بضاعتها بعد')
                ->url($orders.'?tableFilters[fulfillment_status][value]=unfulfilled&'.$merchant),
            Stat::make('قيد التوصيل / تحتاج متابعة توصيل', $s['needs_delivery'])
                ->description('خرجت البضاعة ولم تُسلَّم بعد (تشمل فشل/رفض)')
                ->color($s['needs_delivery'] > 0 ? 'warning' : 'success')
                ->url($orders.'?tableFilters[fulfillment_status][value]=shipped&'.$merchant),
            Stat::make('مبيعات اليوم (ر.س)', $s['sales_today'])
                ->description('إجمالي طلبات اليوم غير الملغية'),
            Stat::make('محصّل اليوم (ر.س)', $s['collected_today'])
                ->description('من سجل التحصيل؛ المسترد اليوم: '.$s['refunded_today'].' ر.س'),
            Stat::make('رصيد متبقٍ مستحق (ر.س)', $s['remaining_total'])
                ->description('مجموع المتبقي على الطلبات القائمة من سجل التحصيل')
                ->color(((float) $s['remaining_total']) > 0 ? 'warning' : 'success'),
            Stat::make('بانتظار الاسترداد', $s['refund_pending'])
                ->description('طلبات فيها مبلغ محصّل يجب إرجاعه')
                ->color($s['refund_pending'] > 0 ? 'danger' : 'success')
                ->url($orders.'?tableFilters[payment_status][value]=refund_pending&'.$merchant),
            Stat::make('استرجاعات مفتوحة', $s['open_returns'])
                ->description('مطلوبة أو معتمدة أو مستلمة جزئيًا')
                ->url($orders.'?'.$merchant),
            Stat::make('مخزون منخفض', $s['low_stock'])
                ->description('المتاح عند حد التنبيه لكل منتج أو دونه')
                ->color($s['low_stock'] > 0 ? 'danger' : 'success')
                ->url(ProductResource::getUrl('index')),
            Stat::make('حجوزات قائمة', $s['active_reservations'])
                ->description('طلبات بحجز نشط؛ وحدات محجوزة: '.$s['reserved_units']),
            Stat::make('استفسارات مفتوحة', $s['open_inquiries'])
                ->description('جديدة أو قيد المتابعة')
                ->url(InquiryResource::getUrl('index').'?tableFilters[status][value]=new'),
            Stat::make('يحتاج مراجعة إدارية', $s['needs_review'])
                ->description('دفع متأخر/زائد أو طلب استعادة وصول ضيف')
                ->color($s['needs_review'] > 0 ? 'danger' : 'success')
                ->url($orders.'?'.$merchant),
            Stat::make('منتجات المؤسسة', $s['products_total'])
                ->description('المنشورة: '.$s['products_published'])
                ->url(ProductResource::getUrl('index')),
        ];
    }
}
