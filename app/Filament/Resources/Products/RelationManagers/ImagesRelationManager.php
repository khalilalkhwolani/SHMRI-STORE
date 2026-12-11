<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\Product;
use App\Models\ProductImage;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Simple multi-image product gallery (product_images). The main image lives
 * on products.image_path; gallery images are ordered by sort_order.
 */
class ImagesRelationManager extends RelationManager
{
    protected static string $relationship = 'images';

    protected static ?string $title = 'معرض الصور';

    protected static ?string $modelLabel = 'صورة';

    protected static ?string $pluralModelLabel = 'صور المنتج';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('image_path')->label('الصورة')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])->disk('public')
                ->directory('products/gallery')->imageEditor()->maxSize(5120)->required(),
            TextInput::make('alt_text')->label('النص البديل (وصف الصورة)')->maxLength(200),
            TextInput::make('sort_order')->label('ترتيب العرض')->numeric()->minValue(0)->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image_path')->label('الصورة')->disk('public')->square(),
                TextColumn::make('alt_text')->label('النص البديل')->placeholder('—')->searchable(),
                TextColumn::make('sort_order')->label('الترتيب')->sortable(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->headerActions([
                CreateAction::make()->label('إضافة صورة'),
                Action::make('uploadMany')
                    ->label('رفع عدة صور')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->schema([
                        FileUpload::make('images')->label('الصور')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])->multiple()
                            ->disk('public')->directory('products/gallery')
                            ->maxSize(5120)->maxFiles(20)->required()
                            ->helperText('يمكن اختيار عدة صور من الهاتف أو الكمبيوتر دفعة واحدة.'),
                    ])
                    ->action(function (array $data): void {
                        /** @var Product $product */
                        $product = $this->getOwnerRecord();
                        $nextOrder = (int) $product->images()->max('sort_order') + 1;

                        foreach ((array) $data['images'] as $path) {
                            $product->images()->create([
                                'image_path' => $path,
                                'alt_text' => $product->name,
                                'sort_order' => $nextOrder++,
                            ]);
                        }

                        Notification::make()->success()->title('تم رفع الصور إلى المعرض')->send();
                    }),
            ])
            ->recordActions([
                Action::make('setAsMain')
                    ->label('تعيين كصورة رئيسية')
                    ->icon('heroicon-o-star')
                    ->requiresConfirmation()
                    ->action(function (ProductImage $record): void {
                        /** @var Product $product */
                        $product = $this->getOwnerRecord();
                        $previousMain = $product->image_path;

                        $product->update(['image_path' => $record->image_path]);

                        if ($previousMain && $previousMain !== $record->image_path) {
                            // Keep the previous main image in the gallery.
                            $record->update(['image_path' => $previousMain]);
                        } else {
                            // Avoid duplicating the main image in the gallery;
                            // delete the row without deleting the file.
                            ProductImage::withoutEvents(fn () => $record->delete());
                        }

                        Notification::make()->success()->title('تم تعيين الصورة الرئيسية')->send();
                    }),
                EditAction::make()->label('استبدال / تعديل'),
                DeleteAction::make()->label('حذف')->requiresConfirmation(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->label('حذف المحدد'),
            ]);
    }
}
