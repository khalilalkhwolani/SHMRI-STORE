<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Support\TableDefaults;
use App\Models\Category;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $navigationLabel = 'التصنيفات';

    protected static ?string $modelLabel = 'تصنيف';

    protected static ?string $pluralModelLabel = 'التصنيفات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'المنتجات والمخزون';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('اسم التصنيف')->required()->maxLength(120),
            TextInput::make('slug')->label('الرابط المختصر')->required()->maxLength(150)->unique(ignoreRecord: true)
                ->helperText('تغيير الرابط يكسر الروابط المنشورة الحالية؛ النقل بين التصنيفات الرئيسية لا يحتاج تغييره.'),
            Select::make('parent_id')
                ->label('التصنيف الرئيسي')
                ->helperText('اتركه فارغًا ليكون هذا تصنيفًا رئيسيًا (مثل البلاستيك والورقيات والمنظفات). الهرمية مستويان فقط.')
                ->options(fn (?Category $record): array => Category::query()
                    ->merchant()
                    ->roots()
                    ->when($record !== null, fn ($query) => $query->whereKeyNot($record->id))
                    ->ordered()
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->nullable()
                ->rules([
                    fn (?Category $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if ($value === null || $value === '') {
                            return;
                        }
                        if ($record !== null && (int) $value === (int) $record->id) {
                            $fail('لا يمكن أن يكون التصنيف فرعيًا من نفسه.');
                        }
                        if ($record !== null && $record->children()->exists()) {
                            $fail('هذا التصنيف له تصنيفات فرعية، فلا يمكن جعله فرعيًا من تصنيف آخر.');
                        }
                        $parent = Category::query()->merchant()->roots()->find($value);
                        if ($parent === null) {
                            $fail('التصنيف الرئيسي المحدد غير موجود أو ليس تصنيفًا رئيسيًا.');
                        }
                    },
                ]),
            Textarea::make('description')->label('الوصف')->rows(3),
            TextInput::make('sort_order')->label('ترتيب العرض')->numeric()->minValue(0)->default(0),
            Toggle::make('is_active')->label('نشط')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply($table, 'لا توجد تصنيفات بعد', 'أضف تصنيفًا رئيسيًا مثل البلاستيك أو الورقيات، ثم أضف تصنيفات فرعية تحته عند الحاجة.', 'heroicon-o-squares-2x2', 'ابحث باسم التصنيف…')->columns([
            TextColumn::make('name')->label('التصنيف')->searchable()->sortable()
                ->formatStateUsing(fn (Category $record): string => $record->parent_id === null
                    ? $record->name
                    : '— '.$record->name),
            TextColumn::make('parent.name')->label('التصنيف الرئيسي')->placeholder('رئيسي')->sortable(),
            TextColumn::make('slug')->label('الرابط')->searchable()->visibleFrom('md')->toggleable(),
            TextColumn::make('sort_order')->label('الترتيب')->sortable()->visibleFrom('md'),
            TextColumn::make('products_count')->label('عدد المنتجات')->counts('products'),
            IconColumn::make('is_active')->label('نشط')->boolean(),
        ])->filters([
            TernaryFilter::make('is_active')->label('نشط'),
            SelectFilter::make('parent_id')->label('النوع')
                ->options(['root' => 'تصنيفات رئيسية فقط', 'child' => 'تصنيفات فرعية فقط'])
                ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                    'root' => $query->whereNull('parent_id'),
                    'child' => $query->whereNotNull('parent_id'),
                    default => $query,
                }),
        ])->recordActions([
            EditAction::make()->label('تعديل')->icon('heroicon-o-pencil-square'),
            Action::make('toggleActive')
                ->authorize('update')
                ->label(fn (Category $record): string => $record->is_active ? 'تعطيل' : 'تفعيل')
                ->icon(fn (Category $record): string => $record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-check-circle')
                ->color(fn (Category $record): string => $record->is_active ? 'gray' : 'success')
                ->action(fn (Category $record) => $record->update(['is_active' => ! $record->is_active])),
            DeleteAction::make()->label('أرشفة')->icon('heroicon-o-archive-box'),
        ])->toolbarActions([
            BulkActionGroup::make([DeleteBulkAction::make()->label('أرشفة المحدد')]),
        ]);
    }

    /**
     * Tree order by default: each main category followed by its
     * subcategories, both levels by sort_order.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('parent')
            ->orderByRaw('(SELECT p.sort_order FROM categories p WHERE p.id = COALESCE(categories.parent_id, categories.id))')
            ->orderByRaw('(categories.parent_id IS NOT NULL)')
            ->orderBy('sort_order')
            ->orderBy('name');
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
