<?php

namespace App\Filament\Widgets;

use App\Models\Inquiry;
use App\Models\Product;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StoreOverviewWidget extends BaseWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('إجمالي المنتجات', Product::query()->merchant()->count()),
            Stat::make('المنتجات المنشورة', Product::query()->merchant()->where('status', 'published')->count()),
            Stat::make('استفسارات جديدة', Inquiry::query()->where('is_presentation', false)->where('status', 'new')->count()),
            Stat::make('مخزون منخفض', Product::query()->merchantPublished()->whereColumn('stock_quantity', '<=', 'low_stock_threshold')->count()),
        ];
    }
}
