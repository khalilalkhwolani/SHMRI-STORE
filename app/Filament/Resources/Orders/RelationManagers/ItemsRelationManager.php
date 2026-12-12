<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Support\TableDefaults;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'بنود الطلب (لقطات تاريخية)';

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
        return TableDefaults::apply($table, 'لا توجد بنود في هذا الطلب', 'بنود الطلب لقطات تاريخية تُحفظ وقت إنشاء الطلب ولا تُعدَّل من هنا.', 'heroicon-o-list-bullet')->columns([
            TextColumn::make('sku')->label('SKU')->visibleFrom('md'),
            TextColumn::make('name')->label('المنتج')->wrap()->weight('bold'),
            TextColumn::make('unit_label')->label('وحدة البيع'),
            TextColumn::make('unit_price')->label('سعر الوحدة')->money('SAR'),
            TextColumn::make('quantity')->label('الكمية'),
            TextColumn::make('line_total')->label('إجمالي البند')->money('SAR')->weight('bold'),
        ])->headerActions([])->recordActions([])->toolbarActions([]);
    }
}
