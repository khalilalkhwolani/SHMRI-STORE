<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\OwnerPreview;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    private ?string $previousImagePath = null;

    /**
     * Save / preview / publish stay reachable at the top of the page
     * instead of only below a long tabbed form. Publish saves first
     * (validation errors abort before anything is published) and then
     * applies the same publish logic as the products table.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveChanges')
                ->label('حفظ')
                ->icon('heroicon-o-check')
                ->keyBindings(['mod+s'])
                ->action(fn () => $this->save(shouldRedirect: false)),
            Action::make('saveAndPublish')
                ->label('حفظ ونشر')
                ->icon('heroicon-o-globe-alt')
                ->color('success')
                ->visible(fn (Product $record): bool => $record->status !== 'published')
                ->authorize('update')
                ->requiresConfirmation()
                ->modalDescription('سيُحفظ المنتج أولًا بكل تعديلاته، ثم يُنشر في المتجر ويظهر للعملاء.')
                ->action(function (Product $record): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    ProductResource::publishProduct($record->fresh());
                    $this->record = $record->fresh();
                    $this->refreshFormData(['status']);
                    Notification::make()->success()->title('تم حفظ المنتج ونشره في المتجر')->send();
                }),
            Action::make('unpublish')
                ->label('إرجاع للمسودة')
                ->icon('heroicon-o-eye-slash')
                ->color('gray')
                ->visible(fn (Product $record): bool => $record->status === 'published')
                ->authorize('update')
                ->requiresConfirmation()
                ->action(function (Product $record): void {
                    $record->update(['status' => 'draft']);
                    $this->record = $record->fresh();
                    $this->refreshFormData(['status']);
                    Notification::make()->success()->title('تم إرجاع المنتج إلى المسودة')->send();
                }),
            Action::make('preview')
                ->label('عرض في المتجر')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (Product $record): string => route('owner-preview.enter', ['to' => '/products/'.$record->slug]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => app(OwnerPreview::class)->isAuthorized(auth()->user())),
        ];
    }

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
