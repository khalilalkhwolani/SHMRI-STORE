<?php

use App\Models\StoreSetting;
use App\Models\User;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('defaults to Tajawal and loads only the selected font on the storefront', function (): void {
    $settings = app(StoreSettings::class);

    expect($settings->get('store_font'))->toBe('tajawal')
        ->and($settings->font()['family'])->toBe('Tajawal');

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('family=Tajawal')
        ->and($html)->toContain("--font-ar: 'Tajawal'")
        ->and($html)->not->toContain('family=Almarai')
        ->and($html)->not->toContain('IBM+Plex');
});

it('switching the font setting applies to the whole storefront immediately', function (): void {
    $admin = User::factory()->admin()->create();

    app(StoreSettings::class)->update(['store_font' => 'almarai'], $admin);

    expect(app(StoreSettings::class)->font()['family'])->toBe('Almarai');

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('family=Almarai')
        ->and($html)->toContain("--font-ar: 'Almarai'")
        ->and($html)->not->toContain('family=Tajawal');

    foreach (array_keys(StoreSettings::FONTS) as $key) {
        app(StoreSettings::class)->update(['store_font' => $key], $admin);
        expect(app(StoreSettings::class)->font()['key'])->toBe($key);
        $this->get('/products')->assertOk()
            ->assertSee('--font-ar:', false);
    }
});

it('rejects an invalid font and falls back safely on a stale stored value', function (): void {
    expect(fn () => app(StoreSettings::class)->update(['store_font' => 'comic-sans']))
        ->toThrow(ValidationException::class);

    StoreSetting::query()->updateOrCreate(['key' => 'store_font'], ['value' => 'not-a-font']);
    cache()->forget('store-settings.values');

    expect(app(StoreSettings::class)->font()['key'])->toBe(StoreSettings::DEFAULT_FONT);
});

it('shows the one-click font switcher with live previews in store settings', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/store-settings')
        ->assertOk()
        ->assertSee('خط المتجر')
        ->assertSee('تجوّل')
        ->assertSee('المراعي')
        ->assertSee('القاهرة')
        ->assertSee('الإسكندرية')
        ->assertSee('مستلزمات أعمالك، في مكان واحد');
});
