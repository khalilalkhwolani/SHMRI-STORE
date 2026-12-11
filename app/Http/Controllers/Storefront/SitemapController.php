<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Product;
use Illuminate\Http\Response;

class SitemapController
{
    public function __invoke(): Response
    {
        return response()->view('sitemap', [
            'products' => Product::query()->published()->select(['slug', 'updated_at'])->get(),
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
