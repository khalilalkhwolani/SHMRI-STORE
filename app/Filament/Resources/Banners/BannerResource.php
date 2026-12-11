<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Models\Banner;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BannerResource extends Resource
{
    protected static ?string $model = Banner::class;

    protected static ?string $navigationLabel = 'البنرات';

    protected static ?string $modelLabel = 'بنر';

    protected static ?string $pluralModelLabel = 'البنرات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 6;

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('العنوان')->required()->maxLength(180),
            TextInput::make('subtitle')->label('النص المساند')->maxLength(300),
            FileUpload::make('image_path')->label('صورة البنر')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])->disk('public')->directory('banners')->maxSize(6144),
            TextInput::make('link_url')->label('الرابط (اختياري)')->url()->maxLength(500),
            TextInput::make('sort_order')->label('ترتيب العرض')->numeric()->minValue(0)->default(0),
            Toggle::make('is_active')->label('مفعل')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('العنوان')->searchable(),
            TextColumn::make('sort_order')->label('الترتيب')->sortable(),
            IconColumn::make('is_active')->label('مفعل')->boolean(),
        ])->recordActions([EditAction::make()->label('تعديل'), DeleteAction::make()->label('حذف')])->defaultSort('sort_order');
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
