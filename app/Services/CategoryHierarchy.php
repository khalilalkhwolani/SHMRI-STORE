<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

/**
 * Canonical two-level category structure (ADR-019, owner directive
 * 2026-12-13): three main categories — البلاستيك، الورقيات، المنظفات —
 * with the existing catalog categories nested under the fitting main.
 *
 * Safety contract (same as the other shmri:* seed/import commands):
 * - Idempotent and create-only: existing categories keep every
 *   owner-edited field (name, description, sort order, active flag).
 * - The only mutation of an existing row is filling an empty
 *   `parent_id` for a known subcategory; a parent the owner already
 *   set in Filament is never changed. Re-running therefore changes
 *   nothing once the tree is organized.
 * - No products, prices or images are created. المنظفات starts empty
 *   on purpose and stays hidden from storefront listings until it has
 *   visible products (see the storefront controllers); its direct
 *   /categories/cleaning-supplies page shows the honest empty state.
 * - Slugs of existing categories are never touched, so every existing
 *   /categories/{slug} link keeps working; no redirect is needed.
 */
class CategoryHierarchy
{
    /**
     * Main categories in display order: slug => [name, sort_order].
     *
     * @var array<string, array{name: string, sort_order: int, description: string}>
     */
    public const ROOTS = [
        'plastic' => [
            'name' => 'البلاستيك',
            'sort_order' => 1,
            'description' => 'المنتجات البلاستيكية ومستلزمات التعبئة والتقديم.',
        ],
        'paper' => [
            'name' => 'الورقيات',
            'sort_order' => 2,
            'description' => 'المنتجات الورقية والكرتونية ومستلزمات التغليف.',
        ],
        'cleaning-supplies' => [
            'name' => 'المنظفات',
            'sort_order' => 3,
            'description' => 'مواد ومستلزمات التنظيف.',
        ],
    ];

    /**
     * Known subcategories by their existing slug => main slug.
     * Mapping basis: the category/product names themselves
     * (أكواب بلاستيكية، أكواب/أكياس ورقية، علب بيتزا كرتونية،
     * رولات مناديل ورقية). علب الصوص (شفافة/سوداء/بيضاء بأغطية محكمة)
     * are plastic sauce pots; the owner can re-parent any of these in
     * Filament and this service will never override that choice.
     *
     * @var array<string, string>
     */
    public const CHILD_PARENT_BY_SLUG = [
        'plastic-cups' => 'plastic',
        'sauce-containers' => 'plastic',
        'paper-cups' => 'paper',
        'packaging-boxes' => 'paper',
        'paper-bags' => 'paper',
        'paper-and-tissues' => 'paper',
    ];

    /**
     * Name fallback for a known subcategory that was created manually
     * with a different slug. Ordered: first match wins, and only
     * parentless merchant categories that are not a main category are
     * considered. «منظف» is checked first so a future cleaning
     * subcategory is never claimed by the paper/plastic words.
     *
     * @var array<string, string> Arabic name fragment => main slug
     */
    private const CHILD_PARENT_BY_NAME = [
        'منظف' => 'cleaning-supplies',
        'بلاستيك' => 'plastic',
        'صوص' => 'plastic',
        'ورق' => 'paper',
        'كرتون' => 'paper',
        'مناديل' => 'paper',
        'تغليف' => 'paper',
    ];

    /**
     * Create the three main categories if missing (create-only) and
     * return them keyed by slug. A slug already taken by a presentation
     * category is reported in `conflicts` and never reused.
     *
     * @return array{roots: array<string, Category>, created: list<string>, conflicts: list<string>}
     */
    public function ensureRoots(bool $active = true): array
    {
        $roots = [];
        $created = [];
        $conflicts = [];

        foreach (self::ROOTS as $slug => $data) {
            $existing = Category::withTrashed()->where('slug', $slug)->first();

            if ($existing !== null && $existing->is_presentation) {
                $conflicts[] = $slug;

                continue;
            }

            $root = Category::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'parent_id' => null,
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'sort_order' => $data['sort_order'],
                    'is_active' => $active,
                    'is_presentation' => false,
                ],
            );

            if ($root->wasRecentlyCreated) {
                $created[] = $slug;
            }

            $roots[$slug] = $root;
        }

        return ['roots' => $roots, 'created' => $created, 'conflicts' => $conflicts];
    }

    /**
     * Attach every known parentless subcategory to its main category.
     * Categories that already have a parent, presentation categories,
     * the main categories themselves and unknown categories are left
     * exactly as they are.
     *
     * @param  array<string, Category>  $roots  keyed by slug, from ensureRoots()
     * @param  list<string>|null  $onlySlugs  restrict to these child slugs
     *                                        (importers must not reorganize
     *                                        unrelated categories)
     * @return array<string, string> attached child slug => main slug
     */
    public function attachKnownChildren(array $roots, ?array $onlySlugs = null): array
    {
        $attached = [];

        $candidates = Category::query()
            ->merchant()
            ->whereNull('parent_id')
            ->whereNotIn('slug', array_keys(self::ROOTS))
            ->when($onlySlugs !== null, fn ($query) => $query->whereIn('slug', $onlySlugs))
            ->get();

        foreach ($candidates as $category) {
            $parentSlug = self::CHILD_PARENT_BY_SLUG[$category->slug]
                ?? $this->parentSlugForName($category->name);

            if ($parentSlug === null || ! isset($roots[$parentSlug])) {
                continue;
            }

            // A category with its own children is a main category the
            // owner built; never demote it into a subcategory.
            if ($category->children()->exists()) {
                continue;
            }

            $category->update(['parent_id' => $roots[$parentSlug]->id]);
            $attached[$category->slug] = $parentSlug;
        }

        return $attached;
    }

    /**
     * Full organize pass used by `shmri:organize-categories`.
     *
     * @return array{created: list<string>, attached: array<string, string>, conflicts: list<string>}
     */
    public function organize(): array
    {
        return DB::transaction(function (): array {
            $result = $this->ensureRoots(active: true);

            return [
                'created' => $result['created'],
                'attached' => $this->attachKnownChildren($result['roots']),
                'conflicts' => $result['conflicts'],
            ];
        });
    }

    private function parentSlugForName(string $name): ?string
    {
        foreach (self::CHILD_PARENT_BY_NAME as $fragment => $parentSlug) {
            if (str_contains($name, $fragment)) {
                return $parentSlug;
            }
        }

        return null;
    }
}
