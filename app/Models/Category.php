<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/**
 * Two-level hierarchy (ADR-019): main categories (parent_id = null —
 * البلاستيك، الورقيات، المنظفات) and their subcategories. Slugs never
 * change when a category is nested, so existing /categories/{slug}
 * links keep working without redirects.
 */
class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['parent_id', 'name', 'slug', 'description', 'sort_order', 'is_active', 'is_presentation'];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'is_presentation' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Hierarchy invariants, enforced for every write path (Filament,
        // importers, seeders): exactly two levels, no self-parenting, and
        // merchant/presentation categories never mix in one tree.
        static::saving(function (Category $category): void {
            if ($category->parent_id === null) {
                return;
            }

            if ($category->exists && (int) $category->parent_id === (int) $category->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'لا يمكن أن يكون التصنيف فرعيًا من نفسه.',
                ]);
            }

            $parent = static::withTrashed()->find($category->parent_id);
            if ($parent === null || $parent->trashed()) {
                throw ValidationException::withMessages([
                    'parent_id' => 'التصنيف الرئيسي المحدد غير موجود.',
                ]);
            }

            if ($parent->parent_id !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'الهرمية مستويان فقط: التصنيف الرئيسي يجب أن يكون تصنيفًا رئيسيًا لا فرعيًا.',
                ]);
            }

            if ((bool) $parent->is_presentation !== (bool) $category->is_presentation) {
                throw ValidationException::withMessages([
                    'parent_id' => 'لا يمكن ربط تصنيف مؤسسة بتصنيف عرض أو العكس.',
                ]);
            }

            if ($category->exists && $category->children()->exists()) {
                throw ValidationException::withMessages([
                    'parent_id' => 'هذا التصنيف له تصنيفات فرعية، فلا يمكن جعله فرعيًا من تصنيف آخر.',
                ]);
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * Ids of this category plus its direct children — the product scope
     * of a main category page/filter. Two levels only, so one hop is
     * the whole subtree.
     *
     * @return list<int>
     */
    public function subtreeIds(): array
    {
        return [$this->id, ...$this->children()->pluck('id')->all()];
    }

    /**
     * Storefront category tree: main categories with their visible
     * subcategories nested in `children`, each carrying a
     * `products_count` (subtree total for a main category, direct
     * count for a subcategory).
     *
     * Empty categories are hidden from listings while they have no
     * visible products in their subtree — المنظفات therefore stays out
     * of navigation/home/filters until its first product is published,
     * then appears automatically. Its direct /categories/{slug} page
     * still resolves and shows the honest empty state. Owner preview
     * shows the whole merchant tree, empty or not.
     *
     * @return Collection<int, Category>
     */
    public static function storefrontTree(bool $ownerPreview = false): Collection
    {
        $roots = static::query()
            ->visibleForStorefront($ownerPreview)
            ->roots()
            ->ordered()
            ->with(['children' => fn ($query) => $query->visibleForStorefront($ownerPreview)])
            ->get();

        $allIds = $roots->flatMap(fn (Category $root) => [$root->id, ...$root->children->pluck('id')])->all();

        $counts = Product::query()
            ->visibleForStorefront($ownerPreview)
            ->whereIn('category_id', $allIds)
            ->groupBy('category_id')
            ->selectRaw('category_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'category_id');

        foreach ($roots as $root) {
            $subtreeCount = (int) ($counts[$root->id] ?? 0);
            foreach ($root->children as $child) {
                $child->setAttribute('products_count', (int) ($counts[$child->id] ?? 0));
                $subtreeCount += (int) ($counts[$child->id] ?? 0);
            }
            $root->setAttribute('products_count', $subtreeCount);

            if (! $ownerPreview) {
                $root->setRelation('children', $root->children
                    ->filter(fn (Category $child): bool => $child->products_count > 0)
                    ->values());
            }
        }

        if (! $ownerPreview) {
            $roots = $roots->filter(fn (Category $root): bool => $root->products_count > 0)->values();
        }

        return $roots;
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('is_presentation', false)
            ->where(fn (Builder $builder) => $builder
                ->whereNull('parent_id')
                ->orWhereHas('parent', fn (Builder $parent) => $parent
                    ->where('is_active', true)
                    ->where('is_presentation', false)));
    }

    public function scopeMerchant(Builder $query): Builder
    {
        return $query->where('is_presentation', false);
    }

    public function scopeVisibleForStorefront(Builder $query, bool $ownerPreview = false): Builder
    {
        // Presentation/demo categories never appear on the storefront;
        // presentation product copies live in merchant categories.
        $query->where('is_presentation', false);

        if ($ownerPreview) {
            return $query;
        }

        // A subcategory is public only while it and its main category
        // are both active; deactivating a main category hides its whole
        // subtree (pages, navigation, filters, sitemap).
        return $query->where('is_active', true)
            ->where(fn (Builder $builder) => $builder
                ->whereNull('parent_id')
                ->orWhereHas('parent', fn (Builder $parent) => $parent
                    ->where('is_active', true)
                    ->where('is_presentation', false)));
    }
}
