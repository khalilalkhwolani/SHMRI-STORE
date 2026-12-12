<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Support\TableDefaults;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StatusHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'statusHistory';

    protected static ?string $title = 'سجل الحالات';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return TableDefaults::apply($table, 'لا يوجد سجل حالات بعد', 'كل تغيير في حالة الطلب أو الدفع أو التنفيذ أو الاسترجاع يُوثَّق هنا بمن نفّذه وسببه.', 'heroicon-o-clock')->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i'),
            TextColumn::make('field')->label('الحقل')->badge()
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'status' => 'حالة الطلب',
                    'payment_status' => 'حالة الدفع',
                    'fulfillment_status' => 'حالة التنفيذ',
                    'return_status' => 'حالة الاسترجاع',
                    'reservation_status' => 'حجز المخزون',
                    default => $state,
                }),
            TextColumn::make('from_status')->label('من')->placeholder('—')
                ->formatStateUsing(fn (?string $state, OrderStatusHistory $record): string => $state === null ? '—' : (match ($record->field) {
                    'status' => Order::STATUS_LABELS[$state] ?? $state,
                    'payment_status' => Order::PAYMENT_LABELS[$state] ?? $state,
                    'fulfillment_status' => Order::FULFILLMENT_LABELS[$state] ?? $state,
                    'return_status' => Order::RETURN_LABELS[$state] ?? $state,
                    default => $state,
                })),
            TextColumn::make('to_status')->label('إلى')->badge()
                ->formatStateUsing(fn (?string $state, OrderStatusHistory $record): string => $state === null ? '—' : (match ($record->field) {
                    'status' => Order::STATUS_LABELS[$state] ?? $state,
                    'payment_status' => Order::PAYMENT_LABELS[$state] ?? $state,
                    'fulfillment_status' => Order::FULFILLMENT_LABELS[$state] ?? $state,
                    'return_status' => Order::RETURN_LABELS[$state] ?? $state,
                    default => $state,
                })),
            TextColumn::make('user.name')->label('نفذها')->placeholder('النظام/العميل'),
            TextColumn::make('reason')->label('السبب')->placeholder('—')->limit(80),
        ])->headerActions([])->recordActions([])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }
}
