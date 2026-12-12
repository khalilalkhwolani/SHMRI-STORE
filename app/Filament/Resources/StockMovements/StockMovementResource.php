<?php

namespace App\Filament\Resources\StockMovements;

use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Support\TableDefaults;
use App\Models\StockMovement;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static ?string $navigationLabel = 'حركات المخزون';

    protected static ?string $modelLabel = 'حركة مخزون';

    protected static ?string $pluralModelLabel = 'حركات المخزون';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-up-down';

    protected static ?int $navigationSort = 3;

    protected static string|\UnitEnum|null $navigationGroup = 'المنتجات والمخزون';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply($table, 'لا توجد حركات مخزون مطابقة', 'كل إضافة أو خصم أو حجز أو صرف أو مرتجع يُسجَّل هنا ولا يُعدَّل. غيّر الفلاتر لعرض الكل.', 'heroicon-o-arrows-up-down', 'ابحث بالمنتج أو المرجع أو رقم الطلب…')->columns([
            TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable()->visibleFrom('md'),
            TextColumn::make('product.name')->label('المنتج')->searchable()->wrap(),
            TextColumn::make('type')->label('النوع')->badge()->formatStateUsing(fn (string $state) => match ($state) {
                'in' => 'إضافة', 'out' => 'خصم', 'reserve' => 'حجز', 'release' => 'تحرير حجز',
                'issue' => 'صرف', 'return' => 'مرتجع', default => $state,
            })->color(fn (string $state): string => match ($state) {
                'in', 'return' => 'success', 'out' => 'danger',
                'reserve' => 'warning', 'issue' => 'info', default => 'gray',
            }),
            TextColumn::make('quantity_delta')->label('أثر الفعلي')->numeric()->weight('bold')
                ->formatStateUsing(fn ($state) => $state > 0 ? '+'.$state : (string) $state)
                ->color(fn ($state): ?string => $state > 0 ? 'success' : ($state < 0 ? 'danger' : null)),
            TextColumn::make('reserved_delta')->label('أثر المحجوز')->numeric()->visibleFrom('lg')
                ->formatStateUsing(fn ($state) => $state > 0 ? '+'.$state : (string) $state),
            TextColumn::make('order.public_reference')->label('الطلب')->placeholder('—')->searchable()->visibleFrom('md'),
            TextColumn::make('user.name')->label('نفذها')->placeholder('النظام')->visibleFrom('lg'),
            TextColumn::make('reference')->label('المرجع')->placeholder('—')->searchable(),
            TextColumn::make('note')->label('السبب')->limit(60)->wrap()->visibleFrom('xl')->toggleable(),
        ])->filters([
            SelectFilter::make('type')->label('النوع')->options(['in' => 'إضافة', 'out' => 'خصم', 'reserve' => 'حجز', 'release' => 'تحرير حجز', 'issue' => 'صرف', 'return' => 'مرتجع']),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
        ];
    }
}
