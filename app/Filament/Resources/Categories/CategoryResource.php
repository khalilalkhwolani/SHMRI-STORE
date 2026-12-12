<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $navigationLabel = 'التصنيفات';

    protected static ?string $modelLabel = 'تصنيف';

    protected static ?string $pluralModelLabel = 'التصنيفات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'الكتالوج';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('اسم التصنيف')->required()->maxLength(120),
            TextInput::make('slug')->label('الرابط المختصر')->required()->maxLength(150)->unique(ignoreRecord: true),
            Textarea::make('description')->label('الوصف')->rows(3),
            TextInput::make('sort_order')->label('ترتيب العرض')->numeric()->minValue(0)->default(0),
            Toggle::make('is_active')->label('نشط')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('التصنيف')->searchable()->sortable(),
            TextColumn::make('slug')->label('الرابط'),
            TextColumn::make('products_count')->label('عدد المنتجات')->counts('products'),
            IconColumn::make('is_active')->label('نشط')->boolean(),
        ])->recordActions([
            EditAction::make()->label('تعديل'),
            Action::make('toggleActive')
                ->authorize('update')
                ->label(fn (Category $record): string => $record->is_active ? 'تعطيل' : 'تفعيل')
                ->icon(fn (Category $record): string => $record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-check-circle')
                ->color(fn (Category $record): string => $record->is_active ? 'gray' : 'success')
                ->action(fn (Category $record) => $record->update(['is_active' => ! $record->is_active])),
            DeleteAction::make()->label('أرشفة'),
        ])->toolbarActions([
            BulkActionGroup::make([DeleteBulkAction::make()->label('أرشفة المحدد')]),
        ])->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
