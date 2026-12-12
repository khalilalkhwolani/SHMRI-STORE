<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Support\TableDefaults;
use App\Models\OrderPaymentRecord;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Collection/refund ledger for the order (append-only; booked through
 * PaymentLedgerService actions, never edited here).
 */
class PaymentRecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'paymentRecords';

    protected static ?string $title = 'سجل التحصيل والاسترداد';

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
        return TableDefaults::apply($table, 'لا توجد حركات تحصيل أو استرداد بعد', 'تُسجَّل هنا كل عملية تحصيل أو استرداد تتم من إجراءات «الدفع والتحصيل» أعلى الصفحة.', 'heroicon-o-banknotes')->columns([
            TextColumn::make('recorded_at')->label('الوقت')->dateTime('Y-m-d H:i'),
            TextColumn::make('type')->label('النوع')->badge()
                ->formatStateUsing(fn (string $state) => OrderPaymentRecord::TYPE_LABELS[$state] ?? $state)
                ->color(fn (string $state) => $state === 'refund' ? 'danger' : 'success'),
            TextColumn::make('amount')->label('المبلغ')->money('SAR'),
            TextColumn::make('method')->label('الطريقة')
                ->formatStateUsing(fn (string $state, OrderPaymentRecord $record) => $record->methodLabel()),
            TextColumn::make('reference')->label('المرجع')->placeholder('—'),
            TextColumn::make('user.name')->label('الفاعل')->placeholder('النظام/المزود'),
            TextColumn::make('note')->label('ملاحظة')->placeholder('—')->limit(60),
        ])->headerActions([])->recordActions([])->toolbarActions([])
            ->defaultSort('recorded_at', 'desc');
    }
}
