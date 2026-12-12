<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Support\TableDefaults;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Simple multi-image product gallery (product_images). The main image lives
 * on products.image_path; gallery images are ordered by sort_order.
 */
class ImagesRelationManager extends RelationManager
{
    private ?string $replacedImagePath = null;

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
        return TableDefaults::apply(
            $table,
            'لا توجد صور إضافية بعد',
            'ارفع عدة صور دفعة واحدة من زر «رفع عدة صور»، ثم رتّبها أو عيّن أيًّا منها كصورة رئيسية.',
            'heroicon-o-photo',
            'ابحث بالنص البديل…',
        )
            ->columns([
                ImageColumn::make('image_path')->label('الصورة')->disk('public')->square()->imageHeight(56),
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
                        /** @var Product $owner */
                        $owner = $this->getOwnerRecord();

                        // Lock the product row so concurrent uploads cannot
                        // allocate the same sort_order range.
                        DB::transaction(function () use ($owner, $data): void {
                            $product = Product::query()->lockForUpdate()->findOrFail($owner->id);
                            $nextOrder = (int) $product->images()->max('sort_order') + 1;

                            foreach ((array) $data['images'] as $path) {
                                $product->images()->create([
                                    'image_path' => $path,
                                    'alt_text' => $product->name,
                                    'sort_order' => $nextOrder++,
                                ]);
                            }
                        });

                        Notification::make()->success()->title('تم رفع الصور إلى المعرض')->send();
                    }),
            ])
            ->recordActions([
                Action::make('setAsMain')
                    ->label('تعيين كصورة رئيسية')
                    ->icon('heroicon-o-star')
                    ->requiresConfirmation()
                    ->action(function (ProductImage $record): void {
                        /** @var Product $owner */
                        $owner = $this->getOwnerRecord();

                        DB::transaction(function () use ($owner, $record): void {
                            $product = Product::query()->lockForUpdate()->findOrFail($owner->id);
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
                        });

                        Notification::make()->success()->title('تم تعيين الصورة الرئيسية')->send();
                    }),
                EditAction::make()->label('استبدال / تعديل')
                    ->before(function (ProductImage $record): void {
                        $this->replacedImagePath = $record->image_path;
                    })
                    ->after(function (ProductImage $record): void {
                        $old = $this->replacedImagePath;
                        $this->replacedImagePath = null;
                        if ($old && $old !== $record->image_path && ! $this->imagePathReferenced($old)) {
                            Storage::disk('public')->delete($old);
                        }
                    }),
                DeleteAction::make()->label('حذف')->requiresConfirmation()
                    ->before(function (Action $action, ProductImage $record): void {
                        // The model hook deletes the file; if the path is
                        // shared (e.g. it is the product main image), delete
                        // only the row and keep the file.
                        if ($this->imagePathReferenced($record->image_path, $record->id)) {
                            ProductImage::withoutEvents(fn () => $record->delete());
                            $action->halt();
                        }
                    }),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->label('حذف المحدد'),
            ]);
    }

    /** Is this file still referenced as a main image or by another gallery row? */
    private function imagePathReferenced(?string $path, ?int $exceptImageId = null): bool
    {
        if (! $path) {
            return false;
        }

        return Product::withTrashed()->where('image_path', $path)->exists()
            || ProductImage::query()->where('image_path', $path)
                ->when($exceptImageId !== null, fn ($query) => $query->whereKeyNot($exceptImageId))
                ->exists();
    }
}
