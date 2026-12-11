<?php

namespace App\Filament\Resources\Orders\RelationManagers;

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
        return $table->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i'),
            TextColumn::make('provider')->label('المزود'),
            TextColumn::make('method')->label('الطريقة'),
            TextColumn::make('status')->label('الحالة')->badge(),
            TextColumn::make('amount')->label('المبلغ')->money('SAR'),
            TextColumn::make('provider_reference')->label('مرجع المزود')->placeholder('—'),
            TextColumn::make('failure_reason')->label('سبب الفشل')->placeholder('—')->limit(60),
        ])->headerActions([])->recordActions([])->toolbarActions([]);
    }
}
