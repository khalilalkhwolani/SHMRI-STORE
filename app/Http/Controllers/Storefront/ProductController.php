<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class ProductController
{
    private const SORTS = ['latest', 'name', 'price_asc', 'price_desc', 'featured'];

    public function index(Request $request): Response
    {
        return $this->catalog($request);
    }

    public function category(Request $request, string $slug): Response
    {
        $category = Category::query()->active()->where('slug', $slug)->firstOrFail();

        return $this->catalog($request, $category);
    }

    public function show(string $slug): Response
    {
        $product = Product::query()
            ->published()
            ->with(['category', 'images'])
            ->where('slug', $slug)
            ->firstOrFail();

        return Inertia::render('Products/Show', [
            'product' => $product,
            'relatedProducts' => Product::query()->published()
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->with('category')
                ->latest()
                ->limit(4)
                ->get(),
        ]);
    }

    private function catalog(Request $request, ?Category $fixedCategory = null): Response
    {
        $filters = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:150'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', self::SORTS)],
            'price_type' => ['nullable', 'string', 'in:fixed,inquiry'],
            'availability' => ['nullable', 'string', 'in:in_stock,out_of_stock'],
            'featured' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'in:12,24,48'],
        ])->validate();

        $query = Product::query()->published()->with('category');

        if ($fixedCategory !== null) {
            $query->where('category_id', $fixedCategory->id);
            $filters['category'] = $fixedCategory->slug;
        } elseif (! empty($filters['category'])) {
            $categorySlug = $filters['category'];
            $query->whereHas('category', fn (Builder $builder) => $builder->where('slug', $categorySlug));
        }

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            // Escape LIKE wildcards so user input is matched literally.
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
            $query->where(function (Builder $builder) use ($escaped): void {
                $builder->whereRaw("name ILIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("sku ILIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("short_description ILIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("description ILIKE ? ESCAPE '!'", ["%{$escaped}%"]);
            });
        }

        if (! empty($filters['price_type'])) {
            $query->where('price_type', $filters['price_type']);
        }

        if (($filters['availability'] ?? null) === 'in_stock') {
            $query->whereColumn('stock_quantity', '>', 'reserved_quantity');
        } elseif (($filters['availability'] ?? null) === 'out_of_stock') {
            $query->whereColumn('stock_quantity', '<=', 'reserved_quantity');
        }

        if (! empty($filters['featured'])) {
            $query->featured();
        }

        match ($filters['sort'] ?? 'latest') {
            'name' => $query->orderBy('name')->orderBy('id'),
            'price_asc' => $query->orderByRaw('price ASC NULLS LAST')->orderBy('id'),
            'price_desc' => $query->orderByRaw('price DESC NULLS LAST')->orderBy('id'),
            'featured' => $query->orderByDesc('is_featured')->latest(),
            default => $query->latest()->orderByDesc('id'),
        };

        $perPage = (int) ($filters['per_page'] ?? 12);

        return Inertia::render('Products/Index', [
            'products' => $query->paginate($perPage)->withQueryString(),
            'categories' => Category::query()
                ->active()
                ->withCount(['products' => fn (Builder $builder) => $builder->published()])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description']),
            'filters' => array_filter([
                'q' => $filters['q'] ?? null,
                'category' => $filters['category'] ?? null,
                'sort' => $filters['sort'] ?? null,
                'price_type' => $filters['price_type'] ?? null,
                'availability' => $filters['availability'] ?? null,
                'featured' => ! empty($filters['featured']) ? true : null,
                'per_page' => $perPage !== 12 ? $perPage : null,
            ], fn ($value): bool => $value !== null && $value !== ''),
            'heading' => $fixedCategory?->name,
            'categoryDescription' => $fixedCategory?->description,
        ]);
    }
}
