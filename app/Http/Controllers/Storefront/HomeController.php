<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Services\OwnerPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(Request $request): Response
    {
        $ownerPreview = app(OwnerPreview::class)->isActive($request);
        $disk = Storage::disk('public');

        // Main categories only (البلاستيك، الورقيات، المنظفات) with
        // subcategories nested in `children` and subtree product
        // counts; empty mains stay hidden until they have products.
        $categories = Category::storefrontTree($ownerPreview)->take(8);

        // Pick one representative visible product image per main
        // category (from anywhere in its subtree) without N+1 queries.
        $subtreeIds = $categories->flatMap(
            fn (Category $category) => [$category->id, ...$category->children->pluck('id')]
        )->all();

        $previewPaths = Product::query()
            ->visibleForStorefront($ownerPreview)
            ->whereNotNull('image_path')
            ->whereIn('category_id', $subtreeIds)
            ->orderByDesc('is_featured')
            ->orderBy('id')
            ->get(['category_id', 'image_path'])
            ->unique('category_id')
            ->pluck('image_path', 'category_id');

        $categories->each(function (Category $category) use ($previewPaths, $disk): void {
            $path = $previewPaths->get($category->id);
            if ($path === null) {
                foreach ($category->children as $child) {
                    $path = $previewPaths->get($child->id);
                    if ($path !== null) {
                        break;
                    }
                }
            }
            $category->setAttribute('preview_image_url', $path ? $disk->url($path) : null);
        });

        $showcaseImages = Product::query()
            ->visibleForStorefront($ownerPreview)
            ->whereNotNull('image_path')
            ->orderBy('id')
            ->limit(6)
            ->get(['id', 'name', 'slug', 'image_path'])
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'image_url' => $p->image_url,
            ])
            ->values();

        return Inertia::render('Home', [
            'heroBanner' => Banner::query()->visibleForStorefront('hero')->orderBy('sort_order')->orderBy('id')->first(),
            'banners' => Banner::query()->visibleForStorefront('strip')->orderBy('sort_order')->orderBy('id')->limit(3)->get(),
            'categories' => $categories,
            'showcaseImages' => $showcaseImages,
            'featuredProducts' => Product::query()
                ->visibleForStorefront($ownerPreview)
                ->featured()
                ->with(['category', 'saleUnits'])
                ->latest()
                ->limit(8)
                ->get(),
            'latestProducts' => Product::query()
                ->visibleForStorefront($ownerPreview)
                ->with(['category', 'saleUnits'])
                ->latest()
                ->limit(8)
                ->get(),
        ]);
    }
}
