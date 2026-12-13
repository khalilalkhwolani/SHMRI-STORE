<?php

use App\Filament\Resources\DeliveryZones\Pages\ListDeliveryZones;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('renders the product form in labelled tabs with an auto slug from the name', function (): void {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)
        ->test(CreateProduct::class)
        ->assertSee('المعلومات الأساسية')
        ->assertSee('الصور والمعرض')
        ->assertSee('المواصفات والمقاسات والتعبئة')
        ->assertSee('التسعير ووحدة البيع')
        ->assertSee('المخزون والتوفر')
        ->assertSee('النشر والظهور وSEO')
        ->set('data.name', 'أكياس بلاستيك كبيرة')
        ->assertSet('data.slug', 'akyas-blastyk-kbyr');
});

it('does not rewrite the slug of an existing product when its name changes', function (): void {
    $owner = User::factory()->owner()->create();
    $product = Product::factory()->create(['name' => 'منتج قائم', 'slug' => 'existing-product']);

    Livewire::actingAs($owner)
        ->test(EditProduct::class, ['record' => $product->id])
        ->set('data.name', 'اسم جديد تمامًا')
        ->assertSet('data.slug', 'existing-product');
});

it('saves and publishes from the edit page header, activating the category', function (): void {
    $owner = User::factory()->owner()->create();
    $category = Category::factory()->create(['is_active' => false]);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'status' => 'draft',
        'published_at' => null,
    ]);

    Livewire::actingAs($owner)
        ->test(EditProduct::class, ['record' => $product->id])
        ->assertActionVisible('saveAndPublish')
        ->assertActionVisible('preview')
        ->callAction('saveAndPublish')
        ->assertHasNoFormErrors();

    expect($product->fresh()->status)->toBe('published')
        ->and($product->fresh()->published_at)->not->toBeNull()
        ->and($category->fresh()->is_active)->toBeTrue();
});

it('shows only state-applicable order actions, grouped, for a pending order', function (): void {
    $owner = User::factory()->owner()->create();
    $order = Order::query()->create([
        'public_reference' => 'SHM-UX'.strtoupper(substr(uniqid(), -6)),
        'guest_name' => 'عميل اختبار',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'total' => '100.00',
    ]);

    Livewire::actingAs($owner)
        ->test(ViewOrder::class, ['record' => $order->id])
        ->assertSee('ملخص الطلب')
        ->assertSee('العميل والتوصيل')
        ->assertSee('المجاميع والدفع والتحصيل')
        ->assertSee('المخزون والحجز والإلغاء')
        ->assertActionVisible('confirm')
        ->assertActionVisible('prepare')
        ->assertActionHidden('dispatch')
        ->assertActionHidden('deliver')
        ->assertActionHidden('approveReturn')
        ->assertActionHidden('receiveReturn')
        ->assertActionHidden('closeReturn');
});

it('keeps sensitive order actions hidden from staff', function (): void {
    $staff = User::factory()->create();
    $order = Order::query()->create([
        'public_reference' => 'SHM-UX'.strtoupper(substr(uniqid(), -6)),
        'guest_name' => 'عميل اختبار',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'total' => '100.00',
    ]);

    Livewire::actingAs($staff)
        ->test(ViewOrder::class, ['record' => $order->id])
        ->assertActionVisible('prepare')
        ->assertActionHidden('confirm')
        ->assertActionHidden('cancel')
        ->assertActionHidden('recordCollection')
        ->assertActionHidden('markRefunded');
});

it('shows Arabic empty states on product and order tables', function (): void {
    $owner = User::factory()->owner()->create();

    Livewire::actingAs($owner)
        ->test(ListProducts::class)
        ->assertSee('لا توجد منتجات بعد');

    Livewire::actingAs($owner)
        ->test(ListOrders::class)
        ->assertSee('لا توجد طلبات مطابقة');
});

it('renders table filters inline inside the toolbar row with search', function (): void {
    $owner = User::factory()->owner()->create();

    foreach ([ListDeliveryZones::class, ListProducts::class, ListOrders::class] as $pageClass) {
        $component = Livewire::actingAs($owner)->test($pageClass);

        expect($component->instance()->getTable()->getFiltersLayout())
            ->toBe(FiltersLayout::Dropdown);

        $component->assertDontSeeHtml('fi-ta-filters-above-content-ctn');
    }
});
