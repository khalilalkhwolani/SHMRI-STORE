<?php

namespace App\Filament\Resources\StockMovements;

use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\StockMovement;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;
    protected static ?string $navigationLabel = 'حركات المخزون';
    protected static ?string $modelLabel = 'حركة مخزون';
    protected static ?string $pluralModelLabel = 'حركات المخزون';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-arrows-up-down';
    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable(),
            TextColumn::make('product.name')->label('المنتج')->searchable(),
            TextColumn::make('type')->label('النوع')->badge()->formatStateUsing(fn (string $state) => $state === 'in' ? 'إضافة' : 'خصم'),
            TextColumn::make('quantity_delta')->label('التغيير')->numeric(),
            TextColumn::make('user.name')->label('نفذها')->placeholder('النظام'),
            TextColumn::make('note')->label('السبب')->limit(60),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
        ];
    }
}
