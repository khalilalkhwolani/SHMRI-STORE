<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\OwnerPreview;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ownerPreview')
                ->label('معاينة المتجر للمالك')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (): string => route('owner-preview.enter', ['to' => '/products']), shouldOpenInNewTab: true)
                ->visible(fn (): bool => app(OwnerPreview::class)->isAuthorized(auth()->user())),
            CreateAction::make()->label('إضافة منتج'),
        ];
    }
}
