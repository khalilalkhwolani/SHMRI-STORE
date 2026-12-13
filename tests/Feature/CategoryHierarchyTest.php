<?php

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** The six pre-hierarchy catalog categories with one product each. */
function hierarchySeedLegacyCatalog(): array
{
    $legacy = [
        ['الأكواب الورقية', 'paper-cups', 1],
        ['الأكواب البلاستيكية', 'plastic-cups', 2],
        ['علب الصوص', 'sauce-containers', 3],
        ['علب التغليف', 'packaging-boxes', 4],
        ['الأكياس الورقية', 'paper-bags', 5],
        ['الورقيات والمناديل', 'paper-and-tissues', 6],
    ];

    $categories = [];
    foreach ($legacy as [$name, $slug, $sort]) {
        $categories[$slug] = Category::query()->create([
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $sort,
            'is_active' => true,
        ]);
        Product::factory()->create([
            'category_id' => $categories[$slug]->id,
            'slug' => $slug.'-product',
            'image_path' => 'products/initial/'.$slug.'.jpg',
        ]);
    }

    return $categories;
}

it('organizes existing categories under the three main categories without touching slugs or products', function (): void {
    $legacy = hierarchySeedLegacyCatalog();
    $productIdsBefore = Product::query()->orderBy('id')->pluck('category_id', 'id')->all();

    $this->artisan('shmri:organize-categories')->assertSuccessful();

    $roots = Category::query()->roots()->ordered()->get();
    expect($roots->pluck('slug')->all())->toBe(['plastic', 'paper', 'cleaning-supplies'])
        ->and($roots->pluck('name')->all())->toBe(['البلاستيك', 'الورقيات', 'المنظفات'])
        ->and(Category::query()->count())->toBe(9);

    $parentSlug = fn (string $slug): ?string => Category::query()->where('slug', $slug)->firstOrFail()->parent?->slug;

    expect($parentSlug('plastic-cups'))->toBe('plastic')
        ->and($parentSlug('sauce-containers'))->toBe('plastic')
        ->and($parentSlug('paper-cups'))->toBe('paper')
        ->and($parentSlug('packaging-boxes'))->toBe('paper')
        ->and($parentSlug('paper-bags'))->toBe('paper')
        ->and($parentSlug('paper-and-tissues'))->toBe('paper');

    // Products, images and links are exactly as before.
    expect(Product::query()->orderBy('id')->pluck('category_id', 'id')->all())->toBe($productIdsBefore)
        ->and(Product::query()->count())->toBe(6);

    foreach (array_keys($legacy) as $slug) {
        $this->get('/categories/'.$slug)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));
    }

    // Main category pages aggregate their whole subtree.
    $this->get('/categories/plastic')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 2)
            ->where('heading', 'البلاستيك')
            ->has('subcategories', 2));
    $this->get('/categories/paper')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 4));
    $this->get('/products?category=plastic')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 2));
});

it('is idempotent and never overwrites owner edits to the tree', function (): void {
    hierarchySeedLegacyCatalog();
    $this->artisan('shmri:organize-categories')->assertSuccessful();

    // Owner edits: rename a main, reorder it, move a subcategory to
    // another main, and deactivate the empty cleaning main.
    $plastic = Category::query()->where('slug', 'plastic')->firstOrFail();
    $plastic->update(['name' => 'البلاستيكيات', 'sort_order' => 9]);
    Category::query()->where('slug', 'sauce-containers')->firstOrFail()
        ->update(['parent_id' => Category::query()->where('slug', 'paper')->value('id')]);
    Category::query()->where('slug', 'cleaning-supplies')->firstOrFail()
        ->update(['is_active' => false]);

    $this->artisan('shmri:organize-categories')->assertSuccessful();
    $this->artisan('shmri:organize-categories')->assertSuccessful();

    expect(Category::query()->count())->toBe(9)
        ->and($plastic->fresh()->name)->toBe('البلاستيكيات')
        ->and($plastic->fresh()->sort_order)->toBe(9)
        ->and(Category::query()->where('slug', 'sauce-containers')->firstOrFail()->parent?->slug)->toBe('paper')
        ->and(Category::query()->where('slug', 'cleaning-supplies')->firstOrFail()->is_active)->toBeFalse();
});

it('attaches a manually created known subcategory by name and leaves unknown categories alone', function (): void {
    $byName = Category::query()->create(['name' => 'أكواب بلاستيكية خاصة', 'slug' => 'special-cups', 'is_active' => true]);
    $unknown = Category::query()->create(['name' => 'أدوات مكتبية', 'slug' => 'office-tools', 'is_active' => true]);

    $this->artisan('shmri:organize-categories')->assertSuccessful();

    expect($byName->fresh()->parent?->slug)->toBe('plastic')
        ->and($unknown->fresh()->parent_id)->toBeNull();
});

it('keeps empty المنظفات out of listings until it has products, without breaking its page', function (): void {
    hierarchySeedLegacyCatalog();
    $this->artisan('shmri:organize-categories')->assertSuccessful();

    // Home + navigation show only the two mains that have products,
    // with subtree counts and nested children.
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('categories', 2)
        ->where('categories.0.slug', 'plastic')
        ->where('categories.0.products_count', 2)
        ->has('categories.0.children', 2)
        ->where('categories.1.slug', 'paper')
        ->where('categories.1.products_count', 4)
        ->has('navCategories', 2)
        ->where('navCategories.0.children.0.slug', 'plastic-cups'));

    // Filter list is tree-ordered and has no cleaning entry.
    $this->get('/products')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('categories', fn ($categories): bool => collect($categories)->pluck('slug')->all() === [
            'plastic', 'plastic-cups', 'sauce-containers',
            'paper', 'paper-cups', 'packaging-boxes', 'paper-bags', 'paper-and-tissues',
        ]));

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('/categories/plastic')
        ->assertSee('/categories/paper-cups')
        ->assertDontSee('cleaning-supplies');

    // The direct page still resolves with the honest empty state.
    $this->get('/categories/cleaning-supplies')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('heading', 'المنظفات')
            ->has('products.data', 0));

    // Once a cleaning subcategory has a published product, the main
    // appears everywhere automatically — no fake products needed.
    $cleaning = Category::query()->where('slug', 'cleaning-supplies')->firstOrFail();
    $detergents = Category::query()->create([
        'parent_id' => $cleaning->id,
        'name' => 'مواد التنظيف',
        'slug' => 'detergents',
        'is_active' => true,
    ]);
    Product::factory()->create(['category_id' => $detergents->id, 'slug' => 'detergent-1']);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('categories', 3)
        ->where('categories.2.slug', 'cleaning-supplies')
        ->where('categories.2.products_count', 1)
        ->has('navCategories', 3));
    $this->get('/categories/cleaning-supplies')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));
    $this->get('/sitemap.xml')->assertOk()->assertSee('/categories/cleaning-supplies');
});

it('hides a whole subtree when its main category is deactivated', function (): void {
    hierarchySeedLegacyCatalog();
    $this->artisan('shmri:organize-categories')->assertSuccessful();

    Category::query()->where('slug', 'plastic')->firstOrFail()->update(['is_active' => false]);

    $this->get('/categories/plastic')->assertNotFound();
    $this->get('/categories/plastic-cups')->assertNotFound();
    $this->get('/products')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 4));
    $this->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('navCategories', 1)
            ->where('navCategories.0.slug', 'paper'));
    $this->get('/sitemap.xml')->assertOk()
        ->assertDontSee('/categories/plastic')
        ->assertDontSee('plastic-cups');
});

it('enforces exactly two hierarchy levels on every write', function (): void {
    $root = Category::query()->create(['name' => 'البلاستيك', 'slug' => 'plastic', 'is_active' => true]);
    $child = Category::query()->create(['parent_id' => $root->id, 'name' => 'أكواب', 'slug' => 'cups', 'is_active' => true]);

    // Self-parenting.
    expect(fn () => $root->update(['parent_id' => $root->id]))
        ->toThrow(ValidationException::class);

    // Third level: a subcategory cannot be a parent.
    expect(fn () => Category::query()->create([
        'parent_id' => $child->id, 'name' => 'فرعي ثالث', 'slug' => 'third', 'is_active' => true,
    ]))->toThrow(ValidationException::class);

    // A main category with children cannot be demoted.
    $other = Category::query()->create(['name' => 'الورقيات', 'slug' => 'paper', 'is_active' => true]);
    expect(fn () => $root->update(['parent_id' => $other->id]))
        ->toThrow(ValidationException::class);

    // Merchant and presentation categories never mix.
    $presentation = Category::query()->create([
        'name' => 'عرض', 'slug' => 'demo-category', 'is_active' => true, 'is_presentation' => true,
    ]);
    expect(fn () => $child->update(['parent_id' => $presentation->id]))
        ->toThrow(ValidationException::class);

    expect($root->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->parent_id)->toBe($root->id);
});

it('preserves the hierarchy through catalog bundle export and import', function (): void {
    Storage::fake('public');
    hierarchySeedLegacyCatalog();
    $this->artisan('shmri:organize-categories')->assertSuccessful();
    foreach (Product::query()->pluck('image_path') as $path) {
        Storage::disk('public')->put($path, 'IMG');
    }

    $bundlePath = sys_get_temp_dir().'/shmri-hierarchy-'.uniqid().'.zip';

    try {
        $this->artisan('shmri:export-catalog', ['output' => $bundlePath])->assertSuccessful();

        $zip = new ZipArchive;
        $zip->open($bundlePath);
        $manifest = json_decode((string) $zip->getFromName('catalog.json'), true);
        $zip->close();
        $parentBySlug = collect($manifest['categories'])->pluck('parent_slug', 'slug');
        expect($manifest['format_version'])->toBe(4)
            ->and($parentBySlug['plastic'])->toBeNull()
            ->and($parentBySlug['plastic-cups'])->toBe('plastic')
            ->and($parentBySlug['paper-and-tissues'])->toBe('paper');

        Product::withTrashed()->forceDelete();
        Category::withTrashed()->forceDelete();
        Storage::fake('public');

        $this->artisan('shmri:import-catalog', ['bundle' => $bundlePath])->assertSuccessful();

        expect(Category::query()->where('slug', 'plastic-cups')->firstOrFail()->parent?->slug)->toBe('plastic')
            ->and(Category::query()->where('slug', 'cleaning-supplies')->firstOrFail()->parent_id)->toBeNull()
            ->and(Product::query()->count())->toBe(6);

        // Default re-import is create-only: an owner re-parenting wins.
        Category::query()->where('slug', 'plastic-cups')->firstOrFail()
            ->update(['parent_id' => Category::query()->where('slug', 'paper')->value('id')]);
        $this->artisan('shmri:import-catalog', ['bundle' => $bundlePath])->assertSuccessful();
        expect(Category::query()->where('slug', 'plastic-cups')->firstOrFail()->parent?->slug)->toBe('paper');

        // --overwrite syncs the parent back as descriptive structure.
        $this->artisan('shmri:import-catalog', ['bundle' => $bundlePath, '--overwrite' => true])->assertSuccessful();
        expect(Category::query()->where('slug', 'plastic-cups')->firstOrFail()->parent?->slug)->toBe('plastic');
    } finally {
        if (is_file($bundlePath)) {
            @unlink($bundlePath);
        }
    }
});

it('lets staff manage parent, order and activation in Filament but not delete categories', function (): void {
    $staff = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $root = Category::query()->create(['name' => 'البلاستيك', 'slug' => 'plastic', 'is_active' => true]);

    expect(Gate::forUser($staff)->allows('create', Category::class))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('update', $root))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('delete', $root))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $root))->toBeTrue();

    Livewire::actingAs($staff)
        ->test(CreateCategory::class)
        ->fillForm([
            'name' => 'الأكواب البلاستيكية',
            'slug' => 'plastic-cups',
            'parent_id' => $root->id,
            'sort_order' => 2,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $child = Category::query()->where('slug', 'plastic-cups')->firstOrFail();
    expect($child->parent_id)->toBe($root->id)
        ->and($child->sort_order)->toBe(2);

    // Re-parenting to root level, reordering and deactivating via edit.
    Livewire::actingAs($staff)
        ->test(EditCategory::class, ['record' => $child->getRouteKey()])
        ->fillForm([
            'name' => 'الأكواب البلاستيكية',
            'slug' => 'plastic-cups',
            'parent_id' => null,
            'sort_order' => 5,
            'is_active' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($child->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->sort_order)->toBe(5)
        ->and($child->fresh()->is_active)->toBeFalse();
});

it('rejects a third hierarchy level through the Filament form', function (): void {
    $owner = User::factory()->owner()->create();
    $root = Category::query()->create(['name' => 'البلاستيك', 'slug' => 'plastic', 'is_active' => true]);
    $child = Category::query()->create(['parent_id' => $root->id, 'name' => 'أكواب', 'slug' => 'cups', 'is_active' => true]);

    // The parent select only offers main categories, and the rule
    // rejects a tampered subcategory parent id.
    Livewire::actingAs($owner)
        ->test(CreateCategory::class)
        ->fillForm([
            'name' => 'فرعي ثالث',
            'slug' => 'third-level',
            'parent_id' => $child->id,
            'sort_order' => 0,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['parent_id']);

    expect(Category::query()->where('slug', 'third-level')->exists())->toBeFalse();
});
