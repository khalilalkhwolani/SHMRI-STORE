<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\PaymentAttemptsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\PaymentRecordsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\ReturnsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\StatusHistoryRelationManager;
use App\Filament\Support\TableDefaults;
use App\Models\Order;
use App\Support\Money;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'الطلبات';

    protected static ?string $modelLabel = 'طلب';

    protected static ?string $pluralModelLabel = 'الطلبات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?int $navigationSort = 1;

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات والعمليات';

    /** Arabic label + colour for a reservation_status value. */
    public static function reservationLabel(?string $state): string
    {
        return match ($state) {
            'active' => 'محجوز للمخزون',
            'issued' => 'صُرف من المخزون',
            'released' => 'حُرّر الحجز',
            'expired' => 'انتهى الحجز',
            'returned' => 'عاد للمخزون',
            default => $state ?? '—',
        };
    }

    public static function reservationColor(?string $state): string
    {
        return match ($state) {
            'active' => 'warning',
            'issued' => 'info',
            'returned' => 'success',
            'expired' => 'danger',
            default => 'gray',
        };
    }

    public static function statusColor(?string $state): string
    {
        return match ($state) {
            'pending' => 'warning',
            'confirmed' => 'info',
            'completed' => 'success',
            'cancelled', 'expired' => 'danger',
            default => 'gray',
        };
    }

    public static function paymentColor(Order $record): string
    {
        return match ($record->payment_status) {
            'paid' => 'success',
            'partially_paid', 'pending' => 'warning',
            'failed', 'paid_late_review', 'refund_pending' => 'danger',
            'refunded', 'partially_refunded' => 'info',
            default => 'gray',
        };
    }

    public static function fulfillmentColor(?string $state): string
    {
        return match ($state) {
            'preparing' => 'warning',
            'shipped' => 'info',
            'delivered', 'picked_up', 'returned_to_warehouse' => 'success',
            'delivery_failed', 'refused' => 'danger',
            'returned' => 'info',
            default => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('ملخص الطلب')
                ->description('رقم الطلب وحالاته الأربع؛ الإجراءات المتاحة أعلى الصفحة تتغير بحسب هذه الحالات وصلاحيتك.')
                ->icon('heroicon-o-shopping-bag')
                ->schema([
                    TextEntry::make('public_reference')->label('رقم الطلب')->copyable()->weight('bold'),
                    TextEntry::make('status')->label('حالة الطلب')->badge()
                        ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state)
                        ->color(fn (string $state): string => self::statusColor($state)),
                    TextEntry::make('payment_status')->label('حالة الدفع')->badge()
                        ->formatStateUsing(fn (string $state, Order $record) => $record->paymentLabel())
                        ->color(fn (Order $record): string => self::paymentColor($record)),
                    TextEntry::make('fulfillment_status')->label('حالة التنفيذ')->badge()
                        ->formatStateUsing(fn (string $state) => Order::FULFILLMENT_LABELS[$state] ?? $state)
                        ->color(fn (string $state): string => self::fulfillmentColor($state)),
                    TextEntry::make('return_status')->label('حالة الاسترجاع')->badge()
                        ->formatStateUsing(fn (string $state) => Order::RETURN_LABELS[$state] ?? $state)
                        ->color(fn (string $state): string => match ($state) {
                            'requested', 'approved', 'partially_received' => 'warning',
                            'received', 'closed' => 'success',
                            'rejected' => 'danger',
                            default => 'gray',
                        }),
                    TextEntry::make('created_at')->label('تاريخ الطلب')->dateTime('Y-m-d H:i'),
                    TextEntry::make('confirmed_at')->label('تاريخ التأكيد')->dateTime('Y-m-d H:i')->placeholder('لم يُؤكَّد بعد'),
                    TextEntry::make('is_presentation')->label('النطاق')->badge()
                        ->formatStateUsing(fn ($state) => $state ? 'طلب عرض' : 'طلب مؤسسة')
                        ->color(fn ($state) => $state ? 'warning' : 'success'),
                    TextEntry::make('needs_review')->label('يحتاج مراجعة')->badge()
                        ->formatStateUsing(fn ($state) => $state ? 'نعم — راجع السبب أدناه' : 'لا')
                        ->color(fn ($state) => $state ? 'danger' : 'gray'),
                    TextEntry::make('review_reason')->label('سبب المراجعة')->placeholder('—')->columnSpan(2),
                ])->columns(3),
            Section::make('العميل والتوصيل')
                ->icon('heroicon-o-user')
                ->schema([
                    TextEntry::make('guest_name')->label('اسم العميل'),
                    TextEntry::make('guest_phone')->label('الجوال')->copyable(),
                    TextEntry::make('guest_email')->label('البريد')->placeholder('—'),
                    TextEntry::make('fulfillment_method')->label('طريقة الاستلام')->badge()
                        ->formatStateUsing(fn (string $state) => $state === 'delivery' ? 'توصيل' : 'استلام من المتجر'),
                    TextEntry::make('shipping_zone')->label('منطقة التوصيل')->placeholder('—'),
                    TextEntry::make('delivery_time_snapshot')->label('مدة التوصيل المعلنة عند الطلب')->placeholder('—'),
                    TextEntry::make('guest_city')->label('المدينة')->placeholder('—'),
                    TextEntry::make('guest_address')->label('العنوان')->placeholder('—')->columnSpan(2),
                    TextEntry::make('guest_notes')->label('ملاحظات العميل')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('delivery_failure_reason')->label('سبب فشل التوصيل/الرفض')
                        ->placeholder('—')->columnSpanFull()
                        ->visible(fn (Order $record): bool => filled($record->delivery_failure_reason)),
                ])->columns(3),
            Section::make('المجاميع والدفع والتحصيل')
                ->description('المجاميع محسوبة من الخادم وقت الطلب؛ المحصّل والمسترد من سجل التحصيل والاسترداد أسفل الصفحة.')
                ->icon('heroicon-o-banknotes')
                ->schema([
                    TextEntry::make('subtotal')->label('المجموع الفرعي')->money('SAR'),
                    TextEntry::make('shipping_fee')->label('رسوم التوصيل')->money('SAR')
                        ->helperText(fn (Order $record) => $record->free_delivery_applied ? 'توصيل مجاني مطبق (تجاوز الحد في منطقة مشمولة)' : null),
                    TextEntry::make('tax_amount')->label('الضريبة')->money('SAR'),
                    TextEntry::make('total')->label('الإجمالي المستحق')->money('SAR')->weight('bold'),
                    TextEntry::make('payment_method')->label('طريقة الدفع')->placeholder('—')
                        ->formatStateUsing(fn (?string $state, Order $record) => $record->paymentMethodLabel()),
                    TextEntry::make('collected_amount')->label('إجمالي المحصّل')
                        ->state(fn (Order $record) => Money::toDecimal($record->collectedMinor()))->money('SAR'),
                    TextEntry::make('refunded_amount')->label('إجمالي المسترد')
                        ->state(fn (Order $record) => Money::toDecimal($record->refundedMinor()))->money('SAR'),
                    TextEntry::make('remaining_amount')->label('المتبقي المستحق')
                        ->state(fn (Order $record) => Money::toDecimal($record->remainingMinor()))->money('SAR')
                        ->weight('bold')
                        ->color(fn (Order $record): ?string => $record->remainingMinor() > 0 ? 'warning' : 'success'),
                    TextEntry::make('overpaid_amount')->label('زيادة محصّلة (تُسترد)')
                        ->state(fn (Order $record) => Money::toDecimal($record->overpaidMinor()))->money('SAR')
                        ->visible(fn (Order $record): bool => $record->overpaidMinor() > 0),
                ])->columns(4),
            Section::make('المخزون والحجز والإلغاء')
                ->icon('heroicon-o-archive-box')
                ->schema([
                    TextEntry::make('reservation_status')->label('حالة حجز المخزون')->badge()
                        ->formatStateUsing(fn (?string $state) => self::reservationLabel($state))
                        ->color(fn (?string $state): string => self::reservationColor($state)),
                    TextEntry::make('reservation_expires_at')->label('انتهاء الحجز')->dateTime('Y-m-d H:i')->placeholder('—'),
                    TextEntry::make('issued_at')->label('تاريخ صرف المخزون (خروج البضاعة)')->dateTime('Y-m-d H:i')
                        ->placeholder('لم تُصرف البضاعة بعد'),
                    TextEntry::make('cancelled_at')->label('تاريخ الإلغاء')->dateTime('Y-m-d H:i')->placeholder('—'),
                    TextEntry::make('cancellation_reason')->label('سبب الإلغاء')->placeholder('—')->columnSpan(2),
                    TextEntry::make('return_requested_at')->label('تاريخ طلب الاسترجاع')->dateTime('Y-m-d H:i')->placeholder('—'),
                    TextEntry::make('return_reason')->label('سبب الاسترجاع')->placeholder('—')->columnSpan(2),
                ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply(
            $table,
            'لا توجد طلبات مطابقة',
            'لم تصل طلبات بعد، أو لا توجد طلبات مطابقة للبحث والفلاتر الحالية. غيّر الفلاتر لعرض كل الطلبات.',
            'heroicon-o-shopping-bag',
            'ابحث برقم الطلب أو اسم العميل أو الجوال…',
        )
            ->columns([
                TextColumn::make('public_reference')->label('رقم الطلب')->searchable()->sortable()->weight('bold')
                    ->description(fn (Order $record): string => $record->created_at->format('Y-m-d H:i')),
                TextColumn::make('guest_name')->label('العميل')->searchable()->wrap()
                    ->description(fn (Order $record): string => $record->guest_phone),
                TextColumn::make('status')->label('الطلب')->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => self::statusColor($state)),
                TextColumn::make('payment_status')->label('الدفع')->badge()
                    ->formatStateUsing(fn (string $state, Order $record) => $record->paymentLabel())
                    ->color(fn (Order $record): string => self::paymentColor($record)),
                TextColumn::make('fulfillment_status')->label('التنفيذ')->badge()
                    ->formatStateUsing(fn (string $state) => Order::FULFILLMENT_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => self::fulfillmentColor($state))
                    ->visibleFrom('md'),
                TextColumn::make('total')->label('الإجمالي')->money('SAR')->sortable(),
                TextColumn::make('remaining_amount')->label('المتبقي')
                    ->state(fn (Order $record) => Money::toDecimal($record->remainingMinor()))->money('SAR')
                    ->color(fn (Order $record): ?string => $record->remainingMinor() > 0 ? 'warning' : null)
                    ->weight(fn (Order $record): ?string => $record->remainingMinor() > 0 ? 'bold' : null)
                    ->visibleFrom('lg'),
                TextColumn::make('needs_review')->label('مراجعة')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'يحتاج مراجعة' : '—')
                    ->color(fn ($state) => $state ? 'danger' : 'gray'),
                TextColumn::make('is_presentation')->label('النطاق')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'طلب عرض' : 'طلب مؤسسة')
                    ->color(fn ($state) => $state ? 'warning' : 'success')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('حالة الطلب')->options(Order::STATUS_LABELS),
                SelectFilter::make('payment_status')->label('حالة الدفع')->options(Order::PAYMENT_LABELS),
                SelectFilter::make('fulfillment_status')->label('حالة التنفيذ')->options(Order::FULFILLMENT_LABELS),
                SelectFilter::make('return_status')->label('حالة الاسترجاع')->options(Order::RETURN_LABELS),
                TernaryFilter::make('needs_review')->label('يحتاج مراجعة'),
                SelectFilter::make('is_presentation')->label('النطاق')
                    ->options([0 => 'طلبات المؤسسة', 1 => 'طلبات العرض']),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
            PaymentRecordsRelationManager::class,
            ReturnsRelationManager::class,
            PaymentAttemptsRelationManager::class,
            StatusHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
