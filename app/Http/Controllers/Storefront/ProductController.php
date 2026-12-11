<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController
{
    public function index(Request $request): Response
    {
        $query = Product::query()->published()->with('category');

        if ($request->filled('q')) {
            $term = trim((string) $request->string('q'));
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'ilike', "%{$term}%")
                    ->orWhere('sku', 'ilike', "%{$term}%")
                    ->orWhere('short_description', 'ilike', "%{$term}%");
            });
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($builder) => $builder->where('slug', $request->string('category')));
        }

        $sort = $request->string('sort')->toString();
        match ($sort) {
            'name' => $query->orderBy('name'),
            'price_asc' => $query->orderByRaw('price ASC NULLS LAST'),
            'price_desc' => $query->orderByRaw('price DESC NULLS LAST'),
            default => $query->latest(),
        };

        return Inertia::render('Products/Index', [
            'products' => $query->paginate(12)->withQueryString(),
            'categories' => Category::query()
                ->active()
                ->withCount(['products' => fn ($builder) => $builder->published()])
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug']),
            'filters' => $request->only(['q', 'category', 'sort']),
        ]);
    }

    public function show(string $slug): Response
    {
        $product = Product::query()->published()->with('category')->where('slug', $slug)->firstOrFail();

        return Inertia::render('Products/Show', [
            'product' => $product,
            'relatedProducts' => Product::query()->published()
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->with('category')
                ->limit(4)
                ->get(),
        ]);
    }

    public function category(string $slug): Response
    {
        $category = Category::query()->active()->where('slug', $slug)->firstOrFail();
        $products = Product::query()->published()->where('category_id', $category->id)->with('category')->latest()->paginate(12);

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categories' => Category::query()
                ->active()
                ->withCount(['products' => fn ($builder) => $builder->published()])
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug']),
            'filters' => ['category' => $category->slug],
            'heading' => $category->name,
        ]);
    }
}
