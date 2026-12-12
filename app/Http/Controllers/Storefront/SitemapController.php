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
        // Only categories whose subtree actually has published products:
        // a main category is listed when any subcategory has products,
        // and an empty main (المنظفات today) stays out until then.
        $productCategoryIds = Product::query()->merchantPublished()
            ->whereNotNull('category_id')
            ->distinct()
            ->pluck('category_id');

        $parentIds = Category::query()
            ->whereIn('id', $productCategoryIds)
            ->whereNotNull('parent_id')
            ->pluck('parent_id');

        return response()->view('sitemap', [
            'products' => Product::query()->merchantPublished()->select(['slug', 'updated_at'])->orderBy('slug')->get(),
            'categories' => Category::query()->active()
                ->whereIn('id', $productCategoryIds->merge($parentIds)->unique())
                ->select(['slug', 'updated_at'])->orderBy('sort_order')->get(),
            'pages' => StorePage::query()->visibleForStorefront()->select(['slug', 'updated_at'])->orderBy('slug')->get(),
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
