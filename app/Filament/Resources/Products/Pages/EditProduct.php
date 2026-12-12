<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    private ?string $previousImagePath = null;

    protected function beforeSave(): void
    {
        $this->previousImagePath = $this->record instanceof Product ? $this->record->image_path : null;
    }

    protected function afterSave(): void
    {
        // Filament does not delete a replaced upload: remove the orphaned
        // old main image, but only when nothing else references the file
        // (gallery rows or another product may share the path).
        $old = $this->previousImagePath;
        $this->previousImagePath = null;

        if (! $old || ! $this->record instanceof Product || $this->record->image_path === $old) {
            return;
        }

        $referenced = ProductImage::query()->where('image_path', $old)->exists()
            || Product::withTrashed()->where('image_path', $old)->exists();

        if (! $referenced) {
            Storage::disk('public')->delete($old);
        }
    }
}
