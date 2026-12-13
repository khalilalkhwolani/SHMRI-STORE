<?php

use App\Filament\Pages\CatalogImportPage;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function cipCsvFile(string $name = 'catalog.csv'): UploadedFile
{
    $csv = "التصنيف,الصورة,اسم المنتج,وحدة البيع جملة,وحدة البيع للتجزئة,سعر الوحدة جملة,سعر الوحدة تجزئة\n"
        ."ورقيات,,اكواب ورقية 9 انز,كرتون (20 ربطة),ربطه (50 حبة ),110,6.25\n"
        ."منظفات,,فيري ليمون 30 لتر,حبة,حبة,50,50\n"
        .",,,كرتون,ربطة,x,5\n";

    return UploadedFile::fake()->createWithContent($name, $csv);
}

it('checks the file without writing, then executes into drafts with an audit entry', function (): void {
    Storage::fake('public');
    $staff = User::factory()->create(['role' => 'staff']);

    $component = Livewire::actingAs($staff)
        ->test(CatalogImportPage::class)
        ->assertOk()
        ->assertSee('استيراد الكتالوج')
        ->fillForm(['file' => cipCsvFile()])
        ->call('previewImport')
        ->assertHasNoFormErrors()
        ->assertSee('نتيجة فحص الملف')
        ->assertSee('اكواب ورقية 9 انز')
        ->assertSee('سيُنشأ كمسودة')
        ->assertSee('مرفوض');

    // The check is a dry-run: nothing was written anywhere.
    expect(Product::count())->toBe(0)
        ->and(Category::count())->toBe(0)
        ->and(AuditLog::where('action', 'catalog.file_imported')->count())->toBe(0)
        ->and($component->get('preview')['valid'])->toBe(2)
        ->and($component->get('preview')['rejected'])->toBe(1);

    // The checked copy lives on the private disk, never in public.
    $token = $component->get('previewToken');
    expect($token)->not->toBeNull()
        ->and(Storage::disk('local')->exists('catalog-imports/'.$token.'.csv'))->toBeTrue()
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    $component->call('executeImport')
        ->assertSee('نتيجة تنفيذ الاستيراد')
        ->assertSee('أُنشئ كمسودة');

    expect(Product::count())->toBe(2)
        ->and(Product::where('status', 'draft')->count())->toBe(2)
        ->and($component->get('result')['created'])->toBe(2)
        ->and($component->get('result')['rejected'])->toBe(1)
        // The temporary copy is deleted once execution finishes.
        ->and(Storage::disk('local')->exists('catalog-imports/'.$token.'.csv'))->toBeFalse();

    $audit = AuditLog::where('action', 'catalog.file_imported')->sole();
    expect($audit->user_id)->toBe($staff->id)
        ->and($audit->new_values['created'])->toBe(2);
});

it('re-importing the same file through the page creates no duplicates', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CatalogImportPage::class)
        ->fillForm(['file' => cipCsvFile()])
        ->call('previewImport')
        ->call('executeImport');
    expect(Product::count())->toBe(2);

    $second = Livewire::actingAs($admin)
        ->test(CatalogImportPage::class)
        ->fillForm(['file' => cipCsvFile()])
        ->call('previewImport')
        ->assertSee('موجود — سيُتخطى')
        ->call('executeImport');

    expect(Product::count())->toBe(2)
        ->and($second->get('result')['created'])->toBe(0)
        ->and($second->get('result')['skipped'])->toBe(2)
        ->and(AuditLog::where('action', 'catalog.file_imported')->count())->toBe(2);
});

it('refuses to execute before a check, or after the chosen file changes', function (): void {
    $owner = User::factory()->owner()->create();

    // No check yet: execution is a no-op.
    Livewire::actingAs($owner)
        ->test(CatalogImportPage::class)
        ->call('executeImport');
    expect(Product::count())->toBe(0);

    // Checked one file, then chose a different one: execution is blocked
    // until the current file itself is checked.
    $other = UploadedFile::fake()->createWithContent('other.csv',
        "التصنيف,الصورة,اسم المنتج,وحدة البيع جملة,وحدة البيع للتجزئة,سعر الوحدة جملة,سعر الوحدة تجزئة\n"
        ."بلاستيك,,منتج آخر,كرتون,ربطة,80,5\n");

    Livewire::actingAs($owner)
        ->test(CatalogImportPage::class)
        ->fillForm(['file' => cipCsvFile()])
        ->call('previewImport')
        ->fillForm(['file' => $other])
        ->call('executeImport');
    expect(Product::count())->toBe(0)
        ->and(AuditLog::where('action', 'catalog.file_imported')->count())->toBe(0);
});

it('rejects unsupported extensions and unreadable files without writing', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);

    $component = Livewire::actingAs($staff)
        ->test(CatalogImportPage::class)
        ->fillForm(['file' => UploadedFile::fake()->createWithContent('catalog.txt', 'not a catalog')])
        ->call('previewImport');
    expect($component->get('preview'))->toBeNull()
        ->and(Product::count())->toBe(0);

    // Right extension, corrupt content: reported, nothing written, and
    // no temporary copy is left behind.
    $tempFilesBefore = Storage::disk('local')->files('catalog-imports');
    $corrupt = Livewire::actingAs($staff)
        ->test(CatalogImportPage::class)
        ->fillForm(['file' => UploadedFile::fake()->createWithContent('catalog.xlsx', 'not a zip archive')])
        ->call('previewImport');
    expect($corrupt->get('preview'))->toBeNull()
        ->and(Product::count())->toBe(0)
        ->and(Storage::disk('local')->files('catalog-imports'))->toBe($tempFilesBefore);
});

it('forbids users without the product-management permission', function (): void {
    // Every panel role may manage products; a deactivated account loses
    // that permission, and guests never reach the page.
    $inactiveStaff = User::factory()->create(['role' => 'staff', 'is_active' => false]);
    $inactiveOwner = User::factory()->owner()->create(['is_active' => false]);

    $this->get('/admin/catalog-import')->assertRedirect('/admin/login');

    foreach ([$inactiveStaff, $inactiveOwner] as $user) {
        expect($user->can('create', Product::class))->toBeFalse();

        $this->actingAs($user)
            ->get('/admin/catalog-import')
            ->assertForbidden();

        expect(CatalogImportPage::canAccess())->toBeFalse();

        Livewire::actingAs($user)
            ->test(CatalogImportPage::class)
            ->assertForbidden();
    }

    expect(Product::count())->toBe(0);
});

it('serves the page to product managers over HTTP', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);

    $this->actingAs($staff)
        ->get('/admin/catalog-import')
        ->assertOk()
        ->assertSee('استيراد الكتالوج من ملف')
        ->assertSee('فحص الملف وعرض النتائج');
});
