<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Filament\Support\TableDefaults;
use App\Models\Banner;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Home-page content management: the main (hero) banner and the offers
 * strip. Only merchant banners are listed/managed here — presentation
 * records stay isolated and are never edited from the panel.
 */
class BannerResource extends Resource
{
    protected static ?string $model = Banner::class;

    protected static ?string $navigationLabel = 'البنرات والعروض';

    protected static ?string $modelLabel = 'بنر';

    protected static ?string $pluralModelLabel = 'البنرات والعروض';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى والتسويق';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->merchant();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('placement')->label('موضع العرض')->required()->default('strip')
                ->options([
                    'hero' => 'البنر الرئيسي (أعلى الصفحة الرئيسية)',
                    'strip' => 'شريط العروض (أسفل البنر الرئيسي)',
                ])
                ->helperText('يُعرض أول بنر رئيسي مفعّل حسب الترتيب؛ شريط العروض يعرض حتى ثلاثة بنرات مفعّلة.'),
            TextInput::make('title')->label('العنوان')->required()->maxLength(180)
                ->helperText('العنوان الرئيسي كما يظهر للعميل.'),
            TextInput::make('subtitle')->label('النص المساند')->maxLength(300),
            FileUpload::make('image_path')->label('صورة البنر')->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                ->disk('public')->directory('banners')->maxSize(6144)
                ->helperText('اختيارية؛ بدون صورة تظهر صورة المتجر الافتراضية في البنر الرئيسي.'),
            TextInput::make('link_url')->label('رابط الزر/البنر (اختياري)')->maxLength(500)
                ->helperText('رابط داخلي مثل /products أو رابط كامل يبدأ بـ https://')
                ->rule('regex:/^(\/[^\s]*|https?:\/\/[^\s]+)$/'),
            TextInput::make('button_label')->label('نص الزر (للبنر الرئيسي)')->maxLength(80)
                ->placeholder('تصفح المنتجات'),
            TextInput::make('sort_order')->label('ترتيب العرض')->numeric()->minValue(0)->default(0)
                ->helperText('الأصغر يظهر أولًا.'),
            Toggle::make('is_active')->label('مفعّل ويظهر في المتجر')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return TableDefaults::apply($table, 'لا توجد بنرات بعد', 'أضف البنر الرئيسي للصفحة الرئيسية أو بنرات شريط العروض، وفعّل ما تريد ظهوره للعملاء.', 'heroicon-o-photo', 'ابحث بعنوان البنر…')->columns([
            ImageColumn::make('image_path')->label('الصورة')->disk('public')->imageHeight(44),
            TextColumn::make('title')->label('العنوان')->searchable()->wrap()
                ->description(fn (Banner $record): ?string => $record->subtitle),
            TextColumn::make('placement')->label('الموضع')->badge()
                ->formatStateUsing(fn (string $state): string => $state === 'hero' ? 'البنر الرئيسي' : 'شريط العروض'),
            TextColumn::make('sort_order')->label('الترتيب')->sortable()->visibleFrom('md'),
            ToggleColumn::make('is_active')->label('مفعّل'),
        ])->filters([
            TernaryFilter::make('is_active')->label('مفعّل'),
            SelectFilter::make('placement')->label('الموضع')->options([
                'hero' => 'البنر الرئيسي',
                'strip' => 'شريط العروض',
            ]),
        ])->recordActions([EditAction::make()->label('تعديل')->icon('heroicon-o-pencil-square'), DeleteAction::make()->label('حذف')->icon('heroicon-o-trash')])
            ->defaultSort('sort_order')
            ->reorderable('sort_order');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBanners::route('/'),
            'create' => CreateBanner::route('/create'),
            'edit' => EditBanner::route('/{record}/edit'),
        ];
    }
}
