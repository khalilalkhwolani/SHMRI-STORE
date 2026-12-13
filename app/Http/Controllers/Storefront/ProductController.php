<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Services\OwnerPreview;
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
        $ownerPreview = app(OwnerPreview::class)->isActive($request);
        $category = Category::query()->visibleForStorefront($ownerPreview)->where('slug', $slug)->firstOrFail();

        return $this->catalog($request, $category);
    }

    public function show(Request $request, string $slug): Response
    {
        $ownerPreview = app(OwnerPreview::class)->isActive($request);
        $product = Product::query()
            ->visibleForStorefront($ownerPreview)
            ->with(['category', 'images', 'saleUnits'])
            ->where('slug', $slug)
            ->firstOrFail();

        return Inertia::render('Products/Show', [
            'product' => $product,
            'relatedProducts' => Product::query()->visibleForStorefront($ownerPreview)
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->with(['category', 'saleUnits'])
                ->latest()
                ->limit(4)
                ->get(),
        ]);
    }

    private function catalog(Request $request, ?Category $fixedCategory = null): Response
    {
        $ownerPreview = app(OwnerPreview::class)->isActive($request);

        $filters = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:150'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', self::SORTS)],
            'price_type' => ['nullable', 'string', 'in:fixed,inquiry'],
            'availability' => ['nullable', 'string', 'in:in_stock,out_of_stock'],
            'featured' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'in:12,24,48'],
        ])->validate();

        $query = Product::query()->visibleForStorefront($ownerPreview)->with(['category', 'saleUnits']);

        if ($fixedCategory !== null) {
            // A main category page lists its whole subtree; a
            // subcategory page lists only its own products. Slugs are
            // unchanged by nesting, so old links keep working.
            $query->whereIn('category_id', $fixedCategory->subtreeIds());
            $filters['category'] = $fixedCategory->slug;
        } elseif (! empty($filters['category'])) {
            $filterCategory = Category::query()
                ->visibleForStorefront($ownerPreview)
                ->where('slug', $filters['category'])
                ->first();
            if ($filterCategory !== null) {
                $query->whereIn('category_id', $filterCategory->subtreeIds());
            } else {
                // Unknown/inactive slug: match nothing, as before.
                $query->whereRaw('1 = 0');
            }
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
        $showcaseImages = Product::query()
            ->visibleForStorefront($ownerPreview)
            ->whereNotNull('image_path')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'name', 'slug', 'image_path'])
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'image_url' => $p->image_url,
            ])
            ->values();

        return Inertia::render('Products/Index', [
            'products' => $query->paginate($perPage)->withQueryString(),
            // Flat but tree-ordered for the filter list: each main
            // category (subtree count) followed by its subcategories
            // (direct count), linked by parent_id. Empty categories
            // are hidden outside owner preview.
            'categories' => Category::storefrontTree($ownerPreview)
                ->flatMap(fn (Category $root) => collect([$root, ...$root->children])
                    ->map(fn (Category $category): array => [
                        'id' => $category->id,
                        'parent_id' => $category->parent_id,
                        'name' => $category->name,
                        'slug' => $category->slug,
                        'description' => $category->description,
                        'products_count' => $category->products_count,
                    ]))
                ->values(),
            'showcaseImages' => $showcaseImages,
            'filters' => [
                'sort' => $filters['sort'] ?? 'latest',
                ...array_filter([
                    'q' => $filters['q'] ?? null,
                    'category' => $filters['category'] ?? null,
                    'price_type' => $filters['price_type'] ?? null,
                    'availability' => $filters['availability'] ?? null,
                    'featured' => ! empty($filters['featured']) ? true : null,
                    'per_page' => $perPage !== 12 ? $perPage : null,
                ], fn ($value): bool => $value !== null && $value !== ''),
            ],
            'heading' => $fixedCategory?->name,
            'categoryDescription' => $fixedCategory?->description,
            // Additive hierarchy props for the design layer; the
            // current Vue page does not read them yet.
            'categoryParent' => $fixedCategory?->parent_id !== null
                ? $fixedCategory->parent()->visibleForStorefront($ownerPreview)->first(['id', 'name', 'slug'])
                : null,
            'subcategories' => $fixedCategory !== null && $fixedCategory->parent_id === null
                ? $fixedCategory->children()->visibleForStorefront($ownerPreview)
                    ->withCount(['products' => fn (Builder $builder) => $builder->visibleForStorefront($ownerPreview)])
                    ->get(['id', 'parent_id', 'name', 'slug', 'description'])
                : [],
        ]);
    }
}
