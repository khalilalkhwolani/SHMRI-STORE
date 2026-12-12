<?php

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\User;
use App\Services\GuestOrderAccess;
use App\Services\Payments\FakePaymentProvider;
use App\Services\Payments\PaymentProvider;
use App\Services\Payments\PaymentProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function hardeningOrder(): Order
{
    return Order::query()->create([
        'public_reference' => 'SHM-HARD'.strtoupper(substr(uniqid(), -6)),
        'guest_name' => 'عميل اختبار',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'total' => '100.00',
    ]);
}

class HardeningStubPaymentProvider implements PaymentProvider
{
    public function key(): string
    {
        return 'stub';
    }

    public function initiate(Order $order, ?string $amount = null): PaymentAttempt
    {
        throw new RuntimeException('stub only');
    }
}

// ---------- Item 3: guest session grants die with the token ----------

it('revoking the guest token immediately kills existing session access', function (): void {
    $order = hardeningOrder();
    $access = app(GuestOrderAccess::class);
    $raw = $access->issue($order);

    $this->post('/orders/track', ['reference' => $order->public_reference, 'token' => $raw])
        ->assertRedirect("/orders/{$order->public_reference}");
    $this->get("/orders/{$order->public_reference}")->assertOk();
    $this->get("/orders/{$order->public_reference}/invoice")->assertOk();

    $access->revoke($order->fresh());

    // Same browser session, previously granted: now rejected everywhere.
    $this->get("/orders/{$order->public_reference}")->assertForbidden();
    $this->get("/orders/{$order->public_reference}/invoice")->assertForbidden();
    $this->post("/orders/{$order->public_reference}/cancel")->assertForbidden();
});

it('reissuing the guest token kills old sessions and the new token works', function (): void {
    $order = hardeningOrder();
    $access = app(GuestOrderAccess::class);
    $oldRaw = $access->issue($order);

    $this->post('/orders/track', ['reference' => $order->public_reference, 'token' => $oldRaw])
        ->assertRedirect("/orders/{$order->public_reference}");
    $this->get("/orders/{$order->public_reference}")->assertOk();

    $newRaw = $access->issue($order->fresh());

    // Old session grant no longer authorizes; old token no longer verifies.
    $this->get("/orders/{$order->public_reference}")->assertForbidden();
    $this->post('/orders/track', ['reference' => $order->public_reference, 'token' => $oldRaw])
        ->assertSessionHasErrors('token');

    // New token grants fresh access.
    $this->post('/orders/track', ['reference' => $order->public_reference, 'token' => $newRaw])
        ->assertRedirect("/orders/{$order->public_reference}");
    $this->get("/orders/{$order->public_reference}")->assertOk();
});

it('legacy checkout session grant works until revoke or reissue', function (): void {
    $order = hardeningOrder();
    $access = app(GuestOrderAccess::class);
    $access->issue($order);

    // Checkout/fake-payment controllers still store a plain expiry timestamp.
    $this->withSession(['guest_order_access.'.$order->public_reference => now()->addHours(2)->timestamp])
        ->get("/orders/{$order->public_reference}")->assertOk();

    $access->revoke($order->fresh());
    $this->withSession(['guest_order_access.'.$order->public_reference => now()->addHours(2)->timestamp])
        ->get("/orders/{$order->public_reference}")->assertForbidden();

    // A grant issued an hour ago must not survive a reissue happening now.
    $access->issue($order->fresh());
    $this->withSession(['guest_order_access.'.$order->public_reference => now()->addHour()->timestamp])
        ->get("/orders/{$order->public_reference}")->assertForbidden();
});

// ---------- Item 7: payment provider registry ----------

it('payment provider registry registers selects and blocks fake in production', function (): void {
    $registry = app(PaymentProviderRegistry::class);

    expect($registry->has('fake'))->toBeTrue()
        ->and($registry->keys())->toContain('fake')
        ->and($registry->get('fake'))->toBeInstanceOf(FakePaymentProvider::class)
        ->and($registry->get('fake')->key())->toBe('fake')
        ->and($registry->has('nope'))->toBeFalse();

    expect(fn () => $registry->get('nope'))->toThrow(InvalidArgumentException::class);

    // Adding a provider needs registration only, no payment-logic change.
    $registry->register('stub', HardeningStubPaymentProvider::class);
    expect($registry->get('stub'))->toBeInstanceOf(HardeningStubPaymentProvider::class);

    // Fake is hard-blocked in production at selection time too.
    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => app(PaymentProviderRegistry::class)->get('fake'))
            ->toThrow(ValidationException::class);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

// ---------- Item 8: re-import never overwrites owner edits ----------

it('re-importing the initial catalog preserves owner edits to draft products and images', function (): void {
    Storage::fake('public');
    Storage::fake('local');

    $dir = sys_get_temp_dir().'/shmri-hardening-import-'.uniqid();
    mkdir($dir, 0777, true);
    $image = imagecreatetruecolor(800, 600);
    imagefill($image, 0, 0, imagecolorallocate($image, 10, 80, 40));
    imagejpeg($image, $dir.'/a.jpg', 90);
    imagedestroy($image);

    $manifest = $dir.'/manifest.json';
    file_put_contents($manifest, json_encode([
        'categories' => [['slug' => 'hardening-cups', 'name' => 'أكواب', 'sort_order' => 1]],
        'products' => [
            ['key' => 'DRAFT-IMG-H1', 'file' => 'a.jpg', 'name' => 'اسم مستورد', 'slug' => 'hardening-one', 'category' => 'hardening-cups', 'specifications' => ['حالة البيانات' => 'مسودة']],
        ],
    ], JSON_UNESCAPED_UNICODE));

    $this->artisan('shmri:import-initial-catalog', ['--path' => $dir, '--manifest' => $manifest])
        ->assertSuccessful();

    // Owner edits the still-draft product: name, approved price, own image.
    $product = Product::query()->where('sku', 'DRAFT-IMG-H1')->firstOrFail();
    Storage::disk('public')->put('products/owner-photo.jpg', 'owner-image-bytes');
    $product->update([
        'name' => 'اسم عدّله المالك',
        'price_type' => 'fixed',
        'price' => '55.00',
        'unit_label' => 'كرتون',
        'image_path' => 'products/owner-photo.jpg',
    ]);
    $product->images()->create(['image_path' => 'products/gallery/owner-gallery.jpg', 'sort_order' => 1]);
    Storage::disk('public')->put('products/gallery/owner-gallery.jpg', 'gallery-bytes');
    $importedImageBytes = Storage::disk('public')->get('products/initial/draft-img-h1.jpg');

    $this->artisan('shmri:import-initial-catalog', ['--path' => $dir, '--manifest' => $manifest])
        ->assertSuccessful();

    $product->refresh();
    expect($product->name)->toBe('اسم عدّله المالك')
        ->and($product->price_type)->toBe('fixed')
        ->and((string) $product->price)->toBe('55.00')
        ->and($product->unit_label)->toBe('كرتون')
        ->and($product->image_path)->toBe('products/owner-photo.jpg')
        ->and($product->images()->count())->toBe(1)
        ->and(Storage::disk('public')->get('products/owner-photo.jpg'))->toBe('owner-image-bytes')
        ->and(Storage::disk('public')->get('products/gallery/owner-gallery.jpg'))->toBe('gallery-bytes')
        ->and(Storage::disk('public')->get('products/initial/draft-img-h1.jpg'))->toBe($importedImageBytes)
        ->and(Product::query()->where('sku', 'DRAFT-IMG-H1')->count())->toBe(1);
});

// ---------- Item 9: audit for price / publish / sensitive product changes ----------

it('audits product price and publish changes with actor and before after values', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $product = Product::factory()->create([
        'price_type' => 'inquiry',
        'price' => null,
        'status' => 'draft',
        'published_at' => null,
    ]);

    $product->update(['price_type' => 'fixed', 'price' => '120.00']);
    $priceAudit = AuditLog::query()->where('action', 'product.price_changed')
        ->where('auditable_id', $product->id)->firstOrFail();
    expect($priceAudit->user_id)->toBe($admin->id)
        ->and($priceAudit->old_values['price_type'])->toBe('inquiry')
        ->and($priceAudit->new_values['price_type'])->toBe('fixed')
        ->and((string) $priceAudit->new_values['price'])->toBe('120.00');

    $product->update(['status' => 'published']);
    expect(AuditLog::query()->where('action', 'product.published')
        ->where('auditable_id', $product->id)->where('user_id', $admin->id)->exists())->toBeTrue();

    $product->update(['status' => 'draft']);
    $unpublishAudit = AuditLog::query()->where('action', 'product.unpublished')
        ->where('auditable_id', $product->id)->firstOrFail();
    expect($unpublishAudit->old_values['status'])->toBe('published')
        ->and($unpublishAudit->new_values['status'])->toBe('draft');

    // A non-sensitive rename alone writes no price/publish audit entry.
    $before = AuditLog::query()->where('auditable_id', $product->id)->count();
    $product->update(['name' => 'اسم جديد فقط']);
    expect(AuditLog::query()->where('auditable_id', $product->id)->count())->toBe($before);
});

// ---------- Item 10: policies + image file handling ----------

it('inactive users and staff limits hold for product and image policies', function (): void {
    $staff = User::factory()->create();
    $inactiveAdmin = User::factory()->admin()->inactive()->create();
    $product = Product::factory()->create();
    $image = $product->images()->create(['image_path' => 'products/gallery/x.jpg', 'sort_order' => 1]);

    expect(Gate::forUser($inactiveAdmin)->allows('update', $product))->toBeFalse()
        ->and(Gate::forUser($inactiveAdmin)->allows('delete', $image))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('delete', $product))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('delete', $image))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('adjustStock', $product))->toBeFalse();
});

it('replacing the main product image removes the orphaned old file only when unreferenced', function (): void {
    Storage::fake('public');
    $owner = User::factory()->owner()->create();
    Storage::disk('public')->put('products/old-main.jpg', 'old');
    Storage::disk('public')->put('products/new-main.jpg', 'new');
    $product = Product::factory()->create(['image_path' => 'products/old-main.jpg']);

    Livewire::actingAs($owner)
        ->test(EditProduct::class, ['record' => $product->id])
        ->fillForm(['image_path' => ['products/new-main.jpg']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->image_path)->toBe('products/new-main.jpg');
    Storage::disk('public')->assertMissing('products/old-main.jpg');
    Storage::disk('public')->assertExists('products/new-main.jpg');
});
