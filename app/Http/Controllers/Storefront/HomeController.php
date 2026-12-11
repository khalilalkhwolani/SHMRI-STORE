<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(): Response
    {
        return Inertia::render('Home', [
            'banners' => Banner::query()->where('is_active', true)->orderBy('sort_order')->limit(3)->get(),
            'categories' => Category::query()
                ->active()
                ->withCount(['products' => fn ($query) => $query->published()])
                ->orderBy('sort_order')
                ->limit(8)
                ->get(),
            'featuredProducts' => Product::query()->published()->featured()->with('category')->latest()->limit(8)->get(),
            'latestProducts' => Product::query()->published()->with('category')->latest()->limit(8)->get(),
        ]);
    }
}
