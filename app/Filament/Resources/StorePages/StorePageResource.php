<?php

namespace App\Filament\Resources\StorePages;

use App\Filament\Resources\StorePages\Pages\CreateStorePage;
use App\Filament\Resources\StorePages\Pages\EditStorePage;
use App\Filament\Resources\StorePages\Pages\ListStorePages;
use App\Models\StorePage;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StorePageResource extends Resource
{
    protected static ?string $model = StorePage::class;

    protected static ?string $navigationLabel = 'صفحات المتجر';

    protected static ?string $modelLabel = 'صفحة';

    protected static ?string $pluralModelLabel = 'صفحات المتجر';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 5;

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('عنوان الصفحة')->required()->maxLength(180),
            TextInput::make('slug')->label('الرابط المختصر')->required()->maxLength(180)->unique(ignoreRecord: true),
            Textarea::make('body')->label('محتوى الصفحة (نص عادي)')->rows(12)->required(),
            Toggle::make('is_published')->label('نشر الصفحة')->default(false),
            TextInput::make('meta_title')->label('عنوان محركات البحث')->maxLength(180),
            Textarea::make('meta_description')->label('وصف محركات البحث')->rows(2)->maxLength(300),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('الصفحة')->searchable()->sortable(),
            TextColumn::make('slug')->label('الرابط'),
            IconColumn::make('is_published')->label('منشورة')->boolean(),
            TextColumn::make('updated_at')->label('آخر تحديث')->dateTime('Y-m-d')->sortable(),
        ])->recordActions([EditAction::make()->label('تعديل'), DeleteAction::make()->label('حذف')])->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorePages::route('/'),
            'create' => CreateStorePage::route('/create'),
            'edit' => EditStorePage::route('/{record}/edit'),
        ];
    }
}
