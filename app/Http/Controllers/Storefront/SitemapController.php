<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Models\StorePage;
use Illuminate\Http\Response;

class SitemapController
{
    public function __invoke(): Response
    {
        return response()->view('sitemap', [
            'products' => Product::query()->merchantPublished()->select(['slug', 'updated_at'])->orderBy('slug')->get(),
            'categories' => Category::query()->active()->select(['slug', 'updated_at'])->orderBy('sort_order')->get(),
            'pages' => StorePage::query()->visibleForStorefront()->select(['slug', 'updated_at'])->orderBy('slug')->get(),
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
