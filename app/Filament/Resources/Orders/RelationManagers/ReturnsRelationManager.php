<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\OrderReturn;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Return receipts (partial or full), append-only. Each receipt shows
 * its sound/damaged quantities and the refund booked with it in the
 * collection ledger, if any.
 */
class ReturnsRelationManager extends RelationManager
{
    protected static string $relationship = 'returns';

    protected static ?string $title = 'استلامات المرتجع';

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
            TextColumn::make('received_at')->label('وقت الاستلام')->dateTime('Y-m-d H:i'),
            TextColumn::make('lines')->label('البنود المستلمة')
                ->state(fn (OrderReturn $record): string => $record->items
                    ->map(fn ($item) => ($item->orderItem?->name ?? 'بند')
                        .': سليم '.$item->quantity_sound.' / تالف '.$item->quantity_damaged)
                    ->implode('؛ ')),
            TextColumn::make('refund_amount')->label('الاسترداد المرتبط')->money('SAR')->placeholder('—'),
            TextColumn::make('user.name')->label('المستلِم')->placeholder('—'),
            TextColumn::make('note')->label('ملاحظة')->placeholder('—')->limit(60),
        ])->headerActions([])->recordActions([])->toolbarActions([])
            ->defaultSort('received_at', 'desc');
    }
}
