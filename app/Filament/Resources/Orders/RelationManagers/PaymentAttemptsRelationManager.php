<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Support\TableDefaults;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentAttemptsRelationManager extends RelationManager
{
    protected static string $relationship = 'paymentAttempts';

    protected static ?string $title = 'محاولات الدفع';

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
        return TableDefaults::apply($table, 'لا توجد محاولات دفع إلكتروني', 'محاولات الدفع عبر المزود تظهر هنا؛ التحصيل اليدوي يُسجَّل في سجل التحصيل والاسترداد.', 'heroicon-o-credit-card')->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i'),
            TextColumn::make('provider')->label('المزود'),
            TextColumn::make('method')->label('الطريقة'),
            TextColumn::make('status')->label('الحالة')->badge()
                ->color(fn (string $state): string => match ($state) {
                    'succeeded', 'paid', 'completed' => 'success',
                    'failed', 'cancelled' => 'danger',
                    'pending', 'processing' => 'warning',
                    default => 'gray',
                }),
            TextColumn::make('amount')->label('المبلغ')->money('SAR'),
            TextColumn::make('provider_reference')->label('مرجع المزود')->placeholder('—'),
            TextColumn::make('failure_reason')->label('سبب الفشل')->placeholder('—')->limit(60),
        ])->headerActions([])->recordActions([])->toolbarActions([]);
    }
}
