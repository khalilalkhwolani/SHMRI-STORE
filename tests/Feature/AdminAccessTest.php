<?php

use App\Filament\Pages\StoreSettingsPage;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('enforces the owner admin staff permission matrix', function (): void {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create();
    $inactive = User::factory()->admin()->inactive()->create();
    $product = Product::factory()->create();
    $inquiry = Inquiry::query()->create(['name' => 'عميل', 'phone' => '0500000000']);

    // Catalog: everyone active may create/update; delete is owner/admin.
    expect(Gate::forUser($staff)->allows('create', Product::class))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('delete', $product))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $product))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('forceDelete', $product))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('forceDelete', $product))->toBeFalse()
        // Stock adjustment: owner/admin only.
        ->and(Gate::forUser($staff)->allows('adjustStock', $product))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('adjustStock', $product))->toBeTrue()
        // Inquiries: staff follows up, delete is owner/admin, panel create never.
        ->and(Gate::forUser($staff)->allows('update', $inquiry))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('delete', $inquiry))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('create', Inquiry::class))->toBeFalse()
        // Users/settings/audit: staff has no access.
        ->and(Gate::forUser($staff)->allows('viewAny', User::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('viewAny', StoreSetting::class))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('viewAny', AuditLog::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewAny', AuditLog::class))->toBeTrue()
        // Audit log is append-only for everyone.
        ->and(Gate::forUser($owner)->allows('update', AuditLog::query()->create(['action' => 'x'])))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('deleteAny', AuditLog::class))->toBeFalse()
        // Admin cannot manage owner accounts or delete users.
        ->and(Gate::forUser($admin)->allows('update', $owner))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $staff))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $staff))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('delete', $staff))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('delete', $owner))->toBeFalse()
        // Inactive accounts get nothing and cannot enter the panel.
        ->and(Gate::forUser($inactive)->allows('viewAny', Product::class))->toBeFalse()
        ->and($inactive->canAccessPanel(filament()->getPanel('admin')))->toBeFalse()
        ->and($staff->canAccessPanel(filament()->getPanel('admin')))->toBeTrue();
});

it('blocks staff from users settings and audit pages over http', function (): void {
    $owner = User::factory()->owner()->create();
    $staff = User::factory()->create();

    $this->actingAs($staff)->get('/admin/users')->assertForbidden();
    $this->actingAs($staff)->get('/admin/store-settings')->assertForbidden();
    $this->actingAs($staff)->get('/admin/audit-logs')->assertForbidden();
    $this->actingAs($staff)->get('/admin/products')->assertOk();

    $this->actingAs($owner)->get('/admin/users')->assertOk();
    $this->actingAs($owner)->get('/admin/store-settings')->assertOk();
    $this->actingAs($owner)->get('/admin/audit-logs')->assertOk();
});

it('creates a staff account through the filament panel', function (): void {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)
        ->test(CreateUser::class)
        ->fillForm([
            'name' => 'موظف جديد',
            'email' => 'staff@example.test',
            'password' => 'a-strong-password-123',
            'role' => 'staff',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::query()->where('email', 'staff@example.test')->firstOrFail();
    expect($created->role)->toBe('staff')
        ->and($created->password)->not->toBe('a-strong-password-123')
        ->and(AuditLog::query()->where('action', 'user.created')->where('auditable_id', $created->id)->exists())->toBeTrue();
});

it('prevents an admin from granting the owner role', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateUser::class)
        ->fillForm([
            'name' => 'محاولة تصعيد',
            'email' => 'escalate@example.test',
            'password' => 'a-strong-password-123',
            'role' => 'owner',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['role']);

    expect(User::query()->where('email', 'escalate@example.test')->exists())->toBeFalse();
});

it('creates a product with gallery images through the panel and publishes it', function (): void {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)
        ->test(CreateProduct::class)
        ->fillForm([
            'name' => 'منتج من اللوحة',
            'slug' => 'panel-product',
            'sku' => 'PANEL-001',
            'unit_label' => 'كرتون',
            'price_type' => 'inquiry',
            'low_stock_threshold' => 5,
            'status' => 'draft',
            'is_featured' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::query()->where('sku', 'PANEL-001')->firstOrFail();
    $product->images()->create(['image_path' => 'products/gallery/panel-1.jpg', 'alt_text' => 'صورة', 'sort_order' => 1]);

    // Draft is hidden from visitors.
    $this->get('/products/panel-product')->assertNotFound();

    $product->update(['status' => 'published', 'published_at' => now()]);

    $this->get('/products/panel-product')
        ->assertOk()
        ->assertSee('panel-product', false);
});

it('saves store settings through the settings page', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(StoreSettingsPage::class)
        ->fillForm([
            'store_name' => 'الشمري للبلاستيك',
            'mode' => 'inquiry',
            'sales_enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(StoreSetting::query()->where('key', 'mode')->value('value'))->toBe('inquiry');
});

it('rejects svg uploads for product images (stored-xss guard)', function (): void {
    $owner = User::factory()->owner()->create();
    $svg = UploadedFile::fake()->createWithContent(
        'evil.svg',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
    );

    Livewire::actingAs($owner)
        ->test(CreateProduct::class)
        ->fillForm([
            'name' => 'منتج بصورة مرفوضة',
            'slug' => 'svg-product',
            'sku' => 'SVG-001',
            'unit_label' => 'كرتون',
            'price_type' => 'inquiry',
            'low_stock_threshold' => 5,
            'status' => 'draft',
            'is_featured' => false,
            'image_path' => $svg,
        ])
        ->call('create')
        ->assertHasFormErrors(['image_path']);

    expect(Product::query()->where('sku', 'SVG-001')->exists())->toBeFalse();
});
