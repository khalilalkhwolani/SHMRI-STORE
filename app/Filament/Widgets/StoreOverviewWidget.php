<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Inquiries\InquiryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Services\DashboardStats;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Headline indicators from real merchant data only (presentation
 * records excluded in DashboardStats), ordered by operational
 * priority: sales, collection and remaining first, then orders that
 * need action, fulfilment flow, stock, returns and inquiries.
 *
 * Sales, collection and refunds are separate concepts and are never
 * blended into one number (see DashboardStats). Money indicators are
 * owner/admin only, matching the money reports in ReportService;
 * staff see the operational indicators.
 */
class StoreOverviewWidget extends BaseWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 1;

    protected ?string $heading = 'مؤشرات المؤسسة';

    protected ?string $description = 'بيانات المؤسسة الفعلية فقط — بيانات العرض مستبعدة من كل مؤشر. المبيعات من إجماليات الطلبات، والتحصيل والاسترداد من سجل التحصيل، ولا يُخصم أحدهما من الآخر.';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasAnyRole(['owner', 'admin', 'staff']);
    }

    protected function getStats(): array
    {
        $s = app(DashboardStats::class)->all();
        $orders = OrderResource::getUrl('index');
        $merchant = 'tableFilters[is_presentation][value]=0';
        $canSeeMoney = auth()->user()?->hasAnyRole(['owner', 'admin']) ?? false;

        $money = $canSeeMoney ? [
            Stat::make('إجمالي المبيعات (ر.س)', $s['sales_total'])
                ->description('مجموع إجماليات طلبات المؤسسة منذ البداية، دون الملغي والمنتهي، وقبل خصم أي مستردات')
                ->icon('heroicon-o-banknotes'),
            Stat::make('مبيعات اليوم (ر.س)', $s['sales_today'])
                ->description('إجماليات طلبات اليوم غير الملغية والمنتهية بتاريخ إنشائها')
                ->icon('heroicon-o-chart-bar'),
            Stat::make('محصّل اليوم (ر.س)', $s['collected_today'])
                ->description('من سجل التحصيل بتاريخ التسجيل؛ إجمالي المحصّل منذ البداية: '.$s['collected_total'].' ر.س')
                ->icon('heroicon-o-arrow-down-tray'),
            Stat::make('مسترد اليوم (ر.س)', $s['refunded_today'])
                ->description('من سجل الاسترداد بتاريخ التسجيل، منفصل عن المبيعات؛ إجمالي المسترد: '.$s['refunded_total'].' ر.س')
                ->icon('heroicon-o-arrow-uturn-left'),
            Stat::make('رصيد متبقٍ مستحق (ر.س)', $s['remaining_total'])
                ->description('مجموع المتبقي على الطلبات القائمة: الإجمالي ناقص صافي المحصّل لكل طلب من السجل')
                ->icon('heroicon-o-scale')
                ->color(((float) $s['remaining_total']) > 0 ? 'warning' : 'success'),
            Stat::make('بانتظار الاسترداد', $s['refund_pending'])
                ->description('طلبات فيها مبلغ محصّل يجب إرجاعه للعميل')
                ->icon('heroicon-o-clock')
                ->color($s['refund_pending'] > 0 ? 'danger' : 'success')
                ->url($orders.'?tableFilters[payment_status][value]=refund_pending&'.$merchant),
        ] : [];

        $operations = [
            Stat::make('تحتاج إجراءً', $s['action_required'])
                ->description('طلبات مميزة تحتاج قرارًا: تأكيد، أو مراجعة إدارية ('.$s['needs_review'].')، أو استرداد، أو قرار توصيل، أو استرجاع مفتوح')
                ->icon('heroicon-o-exclamation-triangle')
                ->color($s['action_required'] > 0 ? 'warning' : 'success')
                ->url($orders.'?'.$merchant),
            Stat::make('طلبات جديدة بانتظار التأكيد', $s['orders_new'])
                ->description('طلبات مؤسسة بحالة «بانتظار التأكيد» تحتاج تأكيدًا أو إلغاءً')
                ->icon('heroicon-o-bell-alert')
                ->color($s['orders_new'] > 0 ? 'warning' : 'success')
                ->url($orders.'?tableFilters[status][value]=pending&'.$merchant),
            Stat::make('طلبات اليوم', $s['orders_today'])
                ->description('كل طلبات المؤسسة المنشأة اليوم بأي حالة')
                ->icon('heroicon-o-shopping-bag')
                ->url($orders.'?'.$merchant),
            Stat::make('قيد التجهيز', $s['needs_preparation'])
                ->description('طلبات قائمة لم تخرج بضاعتها بعد (لم تُجهَّز أو قيد التجهيز)')
                ->icon('heroicon-o-archive-box')
                ->url($orders.'?tableFilters[fulfillment_status][value]=unfulfilled&'.$merchant),
            Stat::make('قيد التوصيل / تحتاج متابعة', $s['needs_delivery'])
                ->description('خرجت البضاعة ولم تُسلَّم بعد، وتشمل فشل التوصيل ورفض الاستلام')
                ->icon('heroicon-o-truck')
                ->color($s['needs_delivery'] > 0 ? 'warning' : 'success')
                ->url($orders.'?tableFilters[fulfillment_status][value]=shipped&'.$merchant),
            Stat::make('استرجاعات مفتوحة', $s['open_returns'])
                ->description('استرجاع مطلوب أو معتمد أو مستلم جزئيًا ولم يُغلق بعد')
                ->icon('heroicon-o-arrow-path')
                ->color($s['open_returns'] > 0 ? 'warning' : 'success')
                ->url($orders.'?tableFilters[return_status][value]=requested&'.$merchant),
            Stat::make('مخزون منخفض', $s['low_stock'])
                ->description('منتجات مؤسسة مُتتبَّعة المخزون والمتاح منها عند حد التنبيه أو دونه')
                ->icon('heroicon-o-cube')
                ->color($s['low_stock'] > 0 ? 'danger' : 'success')
                ->url(ProductResource::getUrl('index')),
            Stat::make('حجوزات قائمة', $s['active_reservations'])
                ->description('طلبات بحجز مخزون نشط؛ وحدات محجوزة حاليًا: '.$s['reserved_units'])
                ->icon('heroicon-o-lock-closed'),
            Stat::make('استفسارات مفتوحة', $s['open_inquiries'])
                ->description('استفسارات مؤسسة جديدة أو قيد المتابعة')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->color($s['open_inquiries'] > 0 ? 'warning' : 'success')
                ->url(InquiryResource::getUrl('index').'?tableFilters[status][value]=new'),
            Stat::make('منتجات المؤسسة', $s['products_total'])
                ->description('كل منتجات المؤسسة؛ المنشورة منها: '.$s['products_published'])
                ->icon('heroicon-o-squares-2x2')
                ->url(ProductResource::getUrl('index')),
        ];

        return [...$money, ...$operations];
    }
}
