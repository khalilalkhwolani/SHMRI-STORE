<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\PaymentAttemptsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\PaymentRecordsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\ReturnsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\StatusHistoryRelationManager;
use App\Models\Order;
use App\Support\Money;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'الطلبات';

    protected static ?string $modelLabel = 'طلب';

    protected static ?string $pluralModelLabel = 'الطلبات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?int $navigationSort = 2;

    protected static string|UnitEnum|null $navigationGroup = 'العمليات';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('الطلب')->schema([
                TextEntry::make('public_reference')->label('المرجع العام'),
                TextEntry::make('status')->label('حالة الطلب')
                    ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state)->badge(),
                TextEntry::make('payment_status')->label('حالة الدفع')
                    ->formatStateUsing(fn (string $state, Order $record) => $record->paymentLabel())->badge(),
                TextEntry::make('fulfillment_status')->label('حالة التنفيذ')
                    ->formatStateUsing(fn (string $state) => Order::FULFILLMENT_LABELS[$state] ?? $state)->badge(),
                TextEntry::make('return_status')->label('حالة الاسترجاع')->badge()
                    ->formatStateUsing(fn (string $state) => Order::RETURN_LABELS[$state] ?? $state),
                TextEntry::make('reservation_status')->label('حالة حجز المخزون')->badge(),
                TextEntry::make('payment_method')->label('طريقة الدفع')->placeholder('—')
                    ->formatStateUsing(fn (?string $state, Order $record) => $record->paymentMethodLabel()),
                TextEntry::make('fulfillment_method')->label('طريقة الاستلام')
                    ->formatStateUsing(fn (string $state) => $state === 'delivery' ? 'توصيل' : 'استلام من المتجر'),
                TextEntry::make('shipping_zone')->label('منطقة التوصيل')->placeholder('—'),
                TextEntry::make('delivery_time_snapshot')->label('مدة التوصيل المعلنة')->placeholder('—'),
                TextEntry::make('delivery_failure_reason')->label('سبب فشل التوصيل/الرفض')->placeholder('—'),
                TextEntry::make('needs_review')->label('يحتاج مراجعة')
                    ->formatStateUsing(fn ($state) => $state ? 'نعم' : 'لا'),
                TextEntry::make('review_reason')->label('سبب المراجعة')->placeholder('—'),
                TextEntry::make('created_at')->label('تاريخ الطلب')->dateTime('Y-m-d H:i'),
                TextEntry::make('reservation_expires_at')->label('انتهاء الحجز')->dateTime('Y-m-d H:i')->placeholder('—'),
            ])->columns(3),
            Section::make('بيانات الضيف')->schema([
                TextEntry::make('guest_name')->label('الاسم'),
                TextEntry::make('guest_phone')->label('الجوال'),
                TextEntry::make('guest_email')->label('البريد')->placeholder('—'),
                TextEntry::make('guest_city')->label('المدينة')->placeholder('—'),
                TextEntry::make('guest_address')->label('العنوان')->placeholder('—'),
                TextEntry::make('guest_notes')->label('ملاحظات العميل')->placeholder('—'),
            ])->columns(3),
            Section::make('المجاميع (من الخادم)')->schema([
                TextEntry::make('subtotal')->label('المجموع الفرعي')->money('SAR'),
                TextEntry::make('shipping_fee')->label('رسوم التوصيل')->money('SAR')
                    ->helperText(fn (Order $record) => $record->free_delivery_applied ? 'توصيل مجاني مطبق (تجاوز الحد في منطقة مشمولة)' : null),
                TextEntry::make('tax_amount')->label('الضريبة')->money('SAR'),
                TextEntry::make('total')->label('الإجمالي')->money('SAR'),
            ])->columns(4),
            Section::make('التحصيل (من سجل التحصيل والاسترداد)')->schema([
                TextEntry::make('collected_amount')->label('إجمالي المحصّل')
                    ->state(fn (Order $record) => Money::toDecimal($record->collectedMinor()))->money('SAR'),
                TextEntry::make('refunded_amount')->label('إجمالي المسترد')
                    ->state(fn (Order $record) => Money::toDecimal($record->refundedMinor()))->money('SAR'),
                TextEntry::make('remaining_amount')->label('الرصيد المتبقي المستحق')
                    ->state(fn (Order $record) => Money::toDecimal($record->remainingMinor()))->money('SAR'),
                TextEntry::make('overpaid_amount')->label('زيادة محصّلة (تُسترد)')
                    ->state(fn (Order $record) => Money::toDecimal($record->overpaidMinor()))->money('SAR'),
            ])->columns(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable(),
            TextColumn::make('public_reference')->label('المرجع')->searchable(),
            TextColumn::make('guest_name')->label('الضيف')->searchable(),
            TextColumn::make('guest_phone')->label('الجوال')->searchable(),
            TextColumn::make('status')->label('الطلب')->badge()
                ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state),
            TextColumn::make('payment_status')->label('الدفع')->badge()
                ->formatStateUsing(fn (string $state, Order $record) => $record->paymentLabel()),
            TextColumn::make('fulfillment_status')->label('التنفيذ')->badge()
                ->formatStateUsing(fn (string $state) => Order::FULFILLMENT_LABELS[$state] ?? $state),
            TextColumn::make('total')->label('الإجمالي')->money('SAR')->sortable(),
            TextColumn::make('remaining_amount')->label('المتبقي')
                ->state(fn (Order $record) => Money::toDecimal($record->remainingMinor()))->money('SAR'),
            TextColumn::make('is_presentation')->label('النطاق')->badge()
                ->formatStateUsing(fn ($state) => $state ? 'طلب عرض' : 'طلب مؤسسة')
                ->color(fn ($state) => $state ? 'warning' : 'success'),
            TextColumn::make('needs_review')->label('مراجعة')
                ->formatStateUsing(fn ($state) => $state ? '⚠ يحتاج مراجعة' : '—'),
        ])->filters([
            SelectFilter::make('status')->label('حالة الطلب')->options(Order::STATUS_LABELS),
            SelectFilter::make('payment_status')->label('حالة الدفع')->options(Order::PAYMENT_LABELS),
            SelectFilter::make('fulfillment_status')->label('حالة التنفيذ')->options(Order::FULFILLMENT_LABELS),
            SelectFilter::make('return_status')->label('حالة الاسترجاع')->options(Order::RETURN_LABELS),
            SelectFilter::make('is_presentation')->label('النطاق')->options([0 => 'طلبات المؤسسة', 1 => 'طلبات العرض']),
        ])->defaultSort('created_at', 'desc');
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
