<?php

use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('falls back to config defaults and persists overrides', function (): void {
    $settings = app(StoreSettings::class);

    expect($settings->mode())->toBe('inquiry')
        ->and($settings->salesEnabled())->toBeFalse()
        ->and($settings->inquiryEnabled())->toBeTrue()
        ->and($settings->get('contact_phone'))->toBeNull();

    $admin = User::factory()->admin()->create();
    $settings->update(['contact_phone' => '0500000000', 'mode' => 'catalog'], $admin);

    expect(app(StoreSettings::class)->get('contact_phone'))->toBe('0500000000')
        ->and(app(StoreSettings::class)->inquiryEnabled())->toBeFalse();

    $audit = AuditLog::query()->where('action', 'store_settings.updated')->firstOrFail();
    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values['mode'])->toBe('catalog');
});

it('rejects invalid mode and blocks sales activation in production', function (): void {
    $settings = app(StoreSettings::class);

    expect(fn () => $settings->update(['mode' => 'everything']))
        ->toThrow(ValidationException::class);

    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => $settings->update(['mode' => 'sales', 'sales_enabled' => true]))
            ->toThrow(ValidationException::class);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }

    expect(app(StoreSettings::class)->salesEnabled())->toBeFalse();
});

it('blocks inquiry submission in catalog mode and shares settings with the storefront', function (): void {
    app(StoreSettings::class)->update(['mode' => 'catalog']);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('store.mode', 'catalog')
            ->where('store.inquiryEnabled', false)
            ->where('store.salesEnabled', false));

    $this->post('/inquiries', [
        'name' => 'عميل تجريبي',
        'phone' => '0500000000',
        'website' => '',
    ])->assertForbidden();

    expect(Inquiry::query()->count())->toBe(0);
});

it('audits stock adjustments with actor reason and balances', function (): void {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->create(['stock_quantity' => 4]);

    $movement = app(InventoryService::class)->adjust($product, 6, $admin->id, 'استلام من المورد', 'INV-1');

    expect($movement->user_id)->toBe($admin->id)
        ->and($movement->reference)->toBe('INV-1')
        ->and($movement->note)->toBe('استلام من المورد');

    $audit = AuditLog::query()->where('action', 'stock.adjusted')->firstOrFail();
    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->old_values['stock_quantity'])->toBe(4)
        ->and($audit->new_values['stock_quantity'])->toBe(10)
        ->and($audit->new_values['note'])->toBe('استلام من المورد');
});

it('requires a reason and a non-zero delta for stock adjustments', function (): void {
    $product = Product::factory()->create(['stock_quantity' => 4]);

    expect(fn () => app(InventoryService::class)->adjust($product, 1, null, '  '))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(InventoryService::class)->adjust($product, 0, null, 'سبب'))
        ->toThrow(ValidationException::class);

    expect($product->fresh()->stock_quantity)->toBe(4)
        ->and($product->stockMovements()->count())->toBe(0);
});

it('audits role changes and deletions without storing secrets', function (): void {
    $owner = User::factory()->owner()->create();
    $staff = User::factory()->create();

    $this->actingAs($owner);
    $staff->update(['role' => 'admin', 'password' => 'new-secret-password-123']);

    $audit = AuditLog::query()->where('action', 'user.updated')->where('auditable_id', $staff->id)->firstOrFail();
    expect($audit->user_id)->toBe($owner->id)
        ->and($audit->old_values['role'])->toBe('staff')
        ->and($audit->new_values['role'])->toBe('admin')
        ->and(json_encode($audit->new_values))->not->toContain('new-secret-password-123')
        ->and(json_encode($audit->old_values))->not->toContain('password-for-tests-only');

    $product = Product::factory()->create(['name' => 'منتج للحذف']);
    $product->delete();
    expect(AuditLog::query()->where('action', 'product.deleted')->where('auditable_id', $product->id)->exists())->toBeTrue();

    $inquiry = Inquiry::query()->create(['name' => 'عميل', 'phone' => '0500000000']);
    $inquiry->delete();
    expect(AuditLog::query()->where('action', 'inquiry.deleted')->exists())->toBeTrue();
});

it('protects the last active owner from demotion deactivation and deletion', function (): void {
    $owner = User::factory()->owner()->create();

    expect(fn () => $owner->update(['role' => 'admin']))->toThrow(ValidationException::class)
        ->and(fn () => $owner->update(['is_active' => false]))->toThrow(ValidationException::class)
        ->and(fn () => $owner->delete())->toThrow(ValidationException::class);

    $second = User::factory()->owner()->create();
    $owner->update(['role' => 'admin']);
    expect($owner->fresh()->role)->toBe('admin')
        ->and($second->fresh()->role)->toBe('owner');
});
