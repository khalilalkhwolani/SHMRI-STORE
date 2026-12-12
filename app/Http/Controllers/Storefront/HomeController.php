<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    public function __invoke(): Response
    {
        $categories = Category::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->published()])
            ->orderBy('sort_order')
            ->limit(8)
            ->get()
            ->map(function (Category $category): Category {
                // Representative photo from the category's own published
                // products — never a hardcoded image.
                $category->setAttribute('image_url', Product::query()
                    ->published()
                    ->where('category_id', $category->id)
                    ->whereNotNull('image_path')
                    ->latest()
                    ->first()?->image_url);

                return $category;
            });

        $featured = Product::query()->published()->featured()->with('category')->latest()->limit(8)->get();
        if ($featured->isEmpty()) {
            // No owner-flagged featured products yet: showcase the newest
            // published products with photos instead of an empty section.
            $featured = Product::query()->published()->whereNotNull('image_path')
                ->with('category')->latest()->limit(8)->get();
        }

        $latest = Product::query()->published()->with('category')->latest()->limit(8)->get()
            ->reject(fn (Product $product): bool => $featured->contains('id', $product->id))
            ->values();

        return Inertia::render('Home', [
            'banners' => Banner::query()->where('is_active', true)->orderBy('sort_order')->limit(3)->get(),
            'categories' => $categories,
            'featuredProducts' => $featured,
            'latestProducts' => $latest,
            'heroProducts' => $this->heroProducts($featured),
        ]);
    }

    /**
     * Real catalog photos for the hero collage (featured first).
     *
     * @param  Collection<int, Product>  $featured
     * @return Collection<int, Product>
     */
    private function heroProducts(Collection $featured): Collection
    {
        $withPhotos = $featured->filter(fn (Product $product): bool => filled($product->image_url))->values();

        if ($withPhotos->count() < 5) {
            $more = Product::query()->published()->whereNotNull('image_path')
                ->whereNotIn('id', $withPhotos->pluck('id'))
                ->with('category')->latest()->limit(5 - $withPhotos->count())->get();
            $withPhotos = $withPhotos->concat($more)->values();
        }

        return $withPhotos->take(5);
    }
}
