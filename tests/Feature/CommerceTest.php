<?php

use App\Models\AuditLog;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\NewOrderAdminNotification;
use App\Notifications\OrderConfirmationGuestNotification;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\GuestOrderAccess;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function enableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales',
        'sales_enabled' => true,
        'pickup_enabled' => true,
        'cod_enabled' => true,
    ], $extra));
}

function purchasable(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'fixed',
        'price' => '100.00',
        'stock_quantity' => 10,
    ], $attributes));
}

function checkoutPayload(array $overrides = []): array
{
    return array_merge([
        'guest_name' => 'عميل تجريبي',
        'guest_phone' => '0501234567',
        'guest_email' => 'guest@example.test',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
        'idempotency_key' => 'test-key-'.uniqid(),
    ], $overrides);
}

function sessionWithCart(Product $product, int $quantity = 1): Store
{
    $session = new Store('test-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, $quantity);

    return $session;
}

// ---------- Cart ----------

it('cart accepts only published fixed-price products and revalidates server-side', function (): void {
    enableSales();
    $fixed = purchasable();
    $inquiry = Product::factory()->create(['price_type' => 'inquiry', 'price' => null, 'stock_quantity' => 5]);
    $draft = purchasable(['status' => 'draft', 'published_at' => null]);

    $this->post('/cart', ['product_id' => $fixed->id, 'quantity' => 2])->assertRedirect();
    $this->post('/cart', ['product_id' => $inquiry->id])->assertSessionHasErrors('product');
    $this->post('/cart', ['product_id' => $draft->id])->assertNotFound();

    $this->get('/cart')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Cart/Index')
        ->where('cart.subtotal', '200.00')
        ->where('cart.lines.0.quantity', 2));

    $this->patch("/cart/{$fixed->id}", ['quantity' => 3])->assertRedirect();
    $this->get('/cart')->assertInertia(fn (Assert $page) => $page->where('cart.subtotal', '300.00'));

    $this->delete("/cart/{$fixed->id}")->assertRedirect();
    $this->get('/cart')->assertInertia(fn (Assert $page) => $page->where('cart.lines', []));

    // Quantity limits are enforced.
    $this->post('/cart', ['product_id' => $fixed->id, 'quantity' => 100000])
        ->assertSessionHasErrors('quantity');
});

it('cart stays visible with an explanation while sales are disabled, checkout stays closed', function (): void {
    $product = purchasable();
    // Owner requirement: cart/tracking never disappear; the cart page
    // explains inquiry mode, adding explains itself, checkout stays 404.
    $this->get('/cart')->assertOk();
    $this->get('/orders/track')->assertOk();
    $this->post('/cart', ['product_id' => $product->id])
        ->assertRedirect()
        ->assertSessionHas('error');
    $this->get('/checkout')->assertNotFound();
});

// ---------- Checkout / orders / reservation ----------

it('guest checkout creates order with snapshots, reserves atomically and ignores client prices', function (): void {
    Notification::fake();
    enableSales(['admin_notification_email' => 'admin@example.test']);
    $product = purchasable(['stock_quantity' => 5]);

    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 2]);
    $response = $this->post('/checkout', checkoutPayload([
        'total' => '0.01', 'subtotal' => '0.01', // must be ignored
    ]));

    $order = Order::query()->firstOrFail();
    $response->assertRedirect("/orders/{$order->public_reference}");
    expect($order->public_reference)->toMatch('/^SHM-[A-Z0-9]{10}$/')
        ->and((string) $order->subtotal)->toBe('200.00')
        ->and((string) $order->total)->toBe('200.00')
        ->and($order->status)->toBe('pending')
        ->and($order->reservation_status)->toBe('active')
        ->and($order->guest_token_hash)->not->toBeNull()
        ->and(strlen($order->guest_token_hash))->toBe(64);

    $item = $order->items()->firstOrFail();
    expect($item->sku)->toBe($product->sku)
        ->and($item->unit_label)->toBe($product->unit_label)
        ->and((string) $item->unit_price)->toBe('100.00')
        ->and($item->quantity)->toBe(2);

    $product->refresh();
    expect($product->stock_quantity)->toBe(5)
        ->and($product->reserved_quantity)->toBe(2)
        ->and($product->availableQuantity())->toBe(3);

    $movement = StockMovement::query()->where('order_id', $order->id)->firstOrFail();
    expect($movement->type)->toBe('reserve')
        ->and($movement->quantity_delta)->toBe(0)
        ->and($movement->reserved_delta)->toBe(2);

    // Later catalog edits never rewrite the historical snapshot.
    $product->update(['price' => '999.00', 'name' => 'اسم جديد']);
    expect((string) $item->fresh()->unit_price)->toBe('100.00');

    Notification::assertSentOnDemand(NewOrderAdminNotification::class);
    Notification::assertSentOnDemand(OrderConfirmationGuestNotification::class);
});

it('checkout rejects whole order when any line exceeds available stock', function (): void {
    enableSales();
    $a = purchasable(['stock_quantity' => 5]);
    $b = purchasable(['stock_quantity' => 1]);

    $session = sessionWithCart($a, 2);
    app(CartService::class)->add($session, $b, 3);

    expect(fn () => app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'key-short-'.uniqid()))
        ->toThrow(ValidationException::class);

    expect(Order::query()->count())->toBe(0)
        ->and($a->fresh()->reserved_quantity)->toBe(0)
        ->and($b->fresh()->reserved_quantity)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('price change is disclosed and never silently confirmed', function (): void {
    enableSales();
    $product = purchasable(['price' => '100.00']);
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1]);
    $product->update(['price' => '120.00']);

    $this->get('/cart')->assertInertia(fn (Assert $page) => $page
        ->where('cart.has_price_changes', true)
        ->where('cart.lines.0.price_at_add', '100.00')
        ->where('cart.lines.0.unit_price', '120.00'));

    // Without explicit acknowledgement: no order.
    $this->post('/checkout', checkoutPayload())->assertSessionHasErrors('price_change');
    expect(Order::query()->count())->toBe(0);

    // With explicit acknowledgement: order at the new, disclosed price.
    $this->post('/checkout', checkoutPayload(['price_change_acknowledged' => true]))
        ->assertRedirect();
    expect((string) Order::query()->firstOrFail()->total)->toBe('120.00');
});

it('checkout validates Saudi mobile, policy consent and delivery address', function (): void {
    enableSales(['delivery_enabled' => true]);
    $product = purchasable();
    $this->post('/cart', ['product_id' => $product->id]);

    $this->post('/checkout', checkoutPayload(['guest_phone' => '12345']))
        ->assertSessionHasErrors('guest_phone');
    $this->post('/checkout', checkoutPayload(['policy_accepted' => false]))
        ->assertSessionHasErrors('policy_accepted');
    $this->post('/checkout', checkoutPayload(['fulfillment_method' => 'delivery']))
        ->assertSessionHasErrors('guest_address');
    expect(Order::query()->count())->toBe(0);

    // +966 format is accepted and normalized.
    $this->post('/checkout', checkoutPayload(['guest_phone' => '+966501234567']))->assertRedirect();
    expect(Order::query()->firstOrFail()->guest_phone)->toBe('0501234567');
});

it('shipping zones and tax are disclosed from configuration only', function (): void {
    enableSales([
        'delivery_enabled' => true,
        'tax_enabled' => true,
        'tax_rate_percent' => '15.00',
        'prices_include_tax' => false,
    ]);
    DeliveryZone::query()->create(['name' => 'منطقة تجريبية', 'fee' => '25.00', 'is_active' => true]);
    $product = purchasable(['price' => '200.00']);
    $session = sessionWithCart($product, 1);

    $quote = app(CheckoutService::class)->quote($session, 'delivery', 'منطقة تجريبية');
    expect($quote['subtotal'])->toBe('200.00')
        ->and($quote['shipping_fee'])->toBe('25.00')
        ->and($quote['tax_amount'])->toBe('30.00')
        ->and($quote['total'])->toBe('255.00');

    $result = app(CheckoutService::class)->placeOrder($session, checkoutPayload([
        'fulfillment_method' => 'delivery',
        'shipping_zone' => 'منطقة تجريبية',
        'guest_address' => 'عنوان تجريبي',
    ]), 'key-tax-'.uniqid());
    expect((string) $result['order']->total)->toBe('255.00')
        ->and((string) $result['order']->tax_rate_percent)->toBe('15.00');
});

it('tax cannot be enabled without an approved rate', function (): void {
    expect(fn () => app(StoreSettings::class)->update(['tax_enabled' => true]))
        ->toThrow(ValidationException::class);
});

// ---------- Idempotency ----------

it('idempotency prevents duplicate orders and double reservation, without leaking across sessions', function (): void {
    enableSales();
    $product = purchasable(['stock_quantity' => 5]);
    $key = 'same-key-'.uniqid();

    $session = sessionWithCart($product, 2);
    $first = app(CheckoutService::class)->placeOrder($session, checkoutPayload(), $key);
    expect($first['duplicate'])->toBeFalse();

    // Same session + same key + same content: returns the same order.
    $session2 = new Store('dup', new ArraySessionHandler(120));
    $session2->start();
    $session2->setId($session->getId());
    app(CartService::class)->add($session2, $product, 2);
    $second = app(CheckoutService::class)->placeOrder($session2, checkoutPayload(), $key);
    expect($second['duplicate'])->toBeTrue()
        ->and($second['order']->id)->toBe($first['order']->id)
        ->and(Order::query()->count())->toBe(1)
        ->and($product->fresh()->reserved_quantity)->toBe(2);

    // Same key from another session reveals nothing and creates its own order.
    $other = sessionWithCart($product, 1);
    $third = app(CheckoutService::class)->placeOrder($other, checkoutPayload(['guest_phone' => '0509999999']), $key);
    expect($third['duplicate'])->toBeFalse()
        ->and($third['order']->id)->not->toBe($first['order']->id);

    // Same session+key but different content is rejected.
    $session3 = new Store('dup3', new ArraySessionHandler(120));
    $session3->start();
    $session3->setId($session->getId());
    app(CartService::class)->add($session3, $product, 1);
    expect(fn () => app(CheckoutService::class)->placeOrder($session3, checkoutPayload(), $key))
        ->toThrow(ValidationException::class);
});

// ---------- Order lifecycle / inventory ----------

it('cancel releases reservation once; dispatch issues once; invalid transitions are rejected', function (): void {
    enableSales();
    $admin = User::factory()->admin()->create();
    $product = purchasable(['stock_quantity' => 4]);

    $session = sessionWithCart($product, 3);
    $order = app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k1-'.uniqid())['order'];
    $orders = app(OrderService::class);

    $orders->cancel($order, $admin, 'طلب العميل');
    expect($product->fresh()->reserved_quantity)->toBe(0)
        ->and($order->fresh()->reservation_status)->toBe('released');
    // Double cancel / double release impossible.
    expect(fn () => $orders->cancel($order->fresh(), $admin))->toThrow(ValidationException::class);
    expect(StockMovement::query()->where('type', 'release')->count())->toBe(1);

    $session = sessionWithCart($product, 3);
    $order2 = app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k2-'.uniqid())['order'];
    // Cannot dispatch before preparing, cannot deliver before shipping.
    expect(fn () => $orders->dispatch($order2, $admin))->toThrow(ValidationException::class);
    expect(fn () => $orders->deliver($order2, $admin))->toThrow(ValidationException::class);

    $orders->confirm($order2, $admin);
    $orders->prepare($order2->fresh(), $admin);
    $orders->dispatch($order2->fresh(), $admin);
    $product->refresh();
    expect($product->stock_quantity)->toBe(1)
        ->and($product->reserved_quantity)->toBe(0)
        ->and($order2->fresh()->issued_at)->not->toBeNull();
    // Double issue impossible.
    expect(fn () => $orders->dispatch($order2->fresh(), $admin))->toThrow(ValidationException::class);
    expect(StockMovement::query()->where('type', 'issue')->count())->toBe(1);

    // Pickup order: dispatch = picked_up, then complete.
    expect($order2->fresh()->fulfillment_status)->toBe('picked_up');
    $orders->completePickup($order2->fresh(), $admin);
    expect($order2->fresh()->status)->toBe('completed');
});

it('manual stock adjustment cannot go below reserved quantity', function (): void {
    enableSales();
    $admin = User::factory()->admin()->create();
    $product = purchasable(['stock_quantity' => 5]);
    $session = sessionWithCart($product, 4);
    app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k-'.uniqid());

    expect(fn () => app(InventoryService::class)->adjust($product->fresh(), -2, $admin->id, 'جرد'))
        ->toThrow(ValidationException::class);
    app(InventoryService::class)->adjust($product->fresh(), -1, $admin->id, 'جرد');
    expect($product->fresh()->stock_quantity)->toBe(4);
});

it('reservation expiry releases atomically via command and late payment goes to review', function (): void {
    enableSales(['fake_payment_enabled' => true, 'reservation_expiry_minutes' => 30]);
    $product = purchasable(['stock_quantity' => 2]);
    $session = sessionWithCart($product, 2);
    $order = app(CheckoutService::class)->placeOrder(
        $session, checkoutPayload(['payment_method' => 'fake']), 'k-'.uniqid()
    )['order'];
    $attempt = app(PaymentService::class)->initiate($order);

    $order->update(['reservation_expires_at' => now()->subMinute()]);
    $this->artisan('shmri:expire-reservations')->assertSuccessful();

    $order->refresh();
    expect($order->status)->toBe('expired')
        ->and($order->reservation_status)->toBe('expired')
        ->and($product->fresh()->reserved_quantity)->toBe(0);

    // Delayed callback after expiry: late, needs review, no silent revival.
    $processed = app(PaymentService::class)->handleCallback('fake', $attempt->provider_reference, (string) $attempt->amount, true);
    $order->refresh();
    expect($processed->status)->toBe('late')
        ->and($order->payment_status)->toBe('paid_late_review')
        ->and($order->needs_review)->toBeTrue()
        ->and($order->status)->toBe('expired')
        ->and($product->fresh()->reserved_quantity)->toBe(0);

    // Admin accepts explicitly: re-reserves and confirms.
    $admin = User::factory()->admin()->create();
    app(OrderService::class)->acceptLatePayment($order, $admin);
    $order->refresh();
    expect($order->status)->toBe('confirmed')
        ->and($order->payment_status)->toBe('paid')
        ->and($product->fresh()->reserved_quantity)->toBe(2);
});

it('return flow restocks once and marks refund pending', function (): void {
    enableSales();
    $admin = User::factory()->admin()->create();
    $product = purchasable(['stock_quantity' => 3]);
    $session = sessionWithCart($product, 2);
    $order = app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k-'.uniqid())['order'];
    $orders = app(OrderService::class);
    $orders->markPaidManually($order, $admin);
    $orders->confirm($order->fresh(), $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    $orders->completePickup($order->fresh(), $admin);
    expect($product->fresh()->stock_quantity)->toBe(1);

    $orders->requestReturn($order->fresh(), 'لم يناسبنا', null);
    $orders->decideReturn($order->fresh(), true, $admin);
    $orders->receiveReturn($order->fresh(), $admin);
    $order->refresh();
    expect($product->fresh()->stock_quantity)->toBe(3)
        ->and($order->payment_status)->toBe('refund_pending')
        ->and($order->fulfillment_status)->toBe('returned');
    expect(fn () => $orders->receiveReturn($order->fresh(), $admin))->toThrow(ValidationException::class);

    $orders->markRefunded($order->fresh(), $admin);
    expect($order->fresh()->payment_status)->toBe('refunded')
        ->and($order->fresh()->return_status)->toBe('closed');
});

// ---------- Guest token security ----------

it('guest token is hashed, expiring, revocable and never needed in a URL', function (): void {
    enableSales();
    $product = purchasable();
    $session = sessionWithCart($product, 1);
    $result = app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k-'.uniqid());
    $order = $result['order'];
    $raw = $result['guest_token'];

    expect(strlen($raw))->toBeGreaterThanOrEqual(43) // 256 bits base64url
        ->and($order->guest_token_hash)->toBe(hash('sha256', $raw))
        ->and($order->guest_token_hash)->not->toBe($raw);

    $access = app(GuestOrderAccess::class);
    expect($access->verify($order, $raw))->toBeTrue()
        ->and($access->verify($order, 'wrong-token'))->toBeFalse()
        // Phone alone is not ownership proof.
        ->and($access->verify($order, '', $order->guest_phone))->toBeFalse()
        ->and($access->verify($order, $raw, '0500000000'))->toBeFalse();

    // POST verify grants session access; order page needs the grant.
    $this->get("/orders/{$order->public_reference}")->assertForbidden();
    $this->post('/orders/track', ['reference' => $order->public_reference, 'token' => $raw])
        ->assertRedirect("/orders/{$order->public_reference}");
    $this->get("/orders/{$order->public_reference}")->assertOk();

    // Wrong token / unknown reference: same generic error.
    $this->post('/orders/track', ['reference' => $order->public_reference, 'token' => 'bad'])
        ->assertSessionHasErrors('token');
    $this->post('/orders/track', ['reference' => 'SHM-UNKNOWN99', 'token' => 'bad'])
        ->assertSessionHasErrors('token');

    // Expiry and revocation both block verification.
    $order->update(['guest_token_expires_at' => now()->subDay()]);
    expect($access->verify($order->fresh(), $raw))->toBeFalse();
    $newRaw = $access->issue($order->fresh());
    expect($access->verify($order->fresh(), $raw))->toBeFalse()
        ->and($access->verify($order->fresh(), $newRaw))->toBeTrue();
    $access->revoke($order->fresh());
    expect($access->verify($order->fresh(), $newRaw))->toBeFalse();
});

it('guest can cancel own pending order and view labelled order document', function (): void {
    enableSales();
    $product = purchasable(['stock_quantity' => 3]);
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1]);
    $this->post('/checkout', checkoutPayload())->assertRedirect();
    $order = Order::query()->firstOrFail();

    $this->get("/orders/{$order->public_reference}/invoice")
        ->assertOk()
        ->assertSee('ليس فاتورة ضريبية')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->post("/orders/{$order->public_reference}/cancel")->assertRedirect();
    expect($order->fresh()->status)->toBe('cancelled')
        ->and($product->fresh()->reserved_quantity)->toBe(0);
});

// ---------- Payments ----------

it('fake payment success, failure, duplicate callback and amount mismatch', function (): void {
    enableSales(['fake_payment_enabled' => true]);
    $product = purchasable(['stock_quantity' => 10]);
    $payments = app(PaymentService::class);

    // Success + duplicate callback idempotent.
    $session = sessionWithCart($product, 1);
    $order = app(CheckoutService::class)->placeOrder($session, checkoutPayload(['payment_method' => 'fake']), 'k1-'.uniqid())['order'];
    $attempt = $payments->initiate($order);
    $payments->handleCallback('fake', $attempt->provider_reference, (string) $attempt->amount, true);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->reservation_expires_at)->toBeNull();
    $again = $payments->handleCallback('fake', $attempt->provider_reference, (string) $attempt->amount, true);
    expect($again->status)->toBe('succeeded')
        ->and(PaymentAttempt::query()->where('order_id', $order->id)->count())->toBe(1);

    // Failure keeps reservation until expiry, allows retry state.
    $session = sessionWithCart($product, 1);
    $order2 = app(CheckoutService::class)->placeOrder($session, checkoutPayload(['payment_method' => 'fake']), 'k2-'.uniqid())['order'];
    $attempt2 = $payments->initiate($order2);
    $payments->handleCallback('fake', $attempt2->provider_reference, (string) $attempt2->amount, false);
    expect($order2->fresh()->payment_status)->toBe('failed')
        ->and($order2->fresh()->reservation_status)->toBe('active');

    // Amount mismatch: flagged, never paid.
    $session = sessionWithCart($product, 1);
    $order3 = app(CheckoutService::class)->placeOrder($session, checkoutPayload(['payment_method' => 'fake']), 'k3-'.uniqid())['order'];
    $attempt3 = $payments->initiate($order3);
    $processed = $payments->handleCallback('fake', $attempt3->provider_reference, '1.00', true);
    expect($processed->status)->toBe('mismatch')
        ->and($order3->fresh()->payment_status)->not->toBe('paid')
        ->and($order3->fresh()->needs_review)->toBeTrue();
});

it('fake payment and sales are hard-blocked in production', function (): void {
    enableSales(['fake_payment_enabled' => true]);
    $product = purchasable();
    $session = sessionWithCart($product, 1);
    $order = app(CheckoutService::class)->placeOrder($session, checkoutPayload(['payment_method' => 'fake']), 'k-'.uniqid())['order'];
    $attempt = app(PaymentService::class)->initiate($order);

    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(app(StoreSettings::class)->salesEnabled())->toBeFalse()
            ->and(app(StoreSettings::class)->fakePaymentEnabled())->toBeFalse()
            ->and(array_column(app(StoreSettings::class)->paymentMethods(), 'key'))->not->toContain('fake');
        expect(fn () => app(PaymentService::class)->initiate($order->fresh()))
            ->toThrow(ValidationException::class);
        expect(fn () => app(PaymentService::class)->handleCallback('fake', $attempt->provider_reference, (string) $attempt->amount, true))
            ->toThrow(ValidationException::class);
        expect(fn () => app(StoreSettings::class)->update(['fake_payment_enabled' => true]))
            ->toThrow(ValidationException::class);
        $this->get('/cart')->assertOk(); // visible + explanatory even in production inquiry mode
        $this->get("/payments/fake/{$attempt->provider_reference}")->assertStatus(302); // validation redirect, never the page
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('electronic payment is never offered or accepted without an approved provider', function (): void {
    enableSales(['fake_payment_enabled' => true, 'cod_enabled' => true, 'bank_transfer_enabled' => true]);

    // Customer-facing list: cash on delivery + bank transfer only, even
    // with the internal test provider switched on.
    expect(array_column(app(StoreSettings::class)->paymentMethods(), 'key'))
        ->toBe(['cash_on_delivery', 'bank_transfer']);

    // Server-side: outside the automated test environment an order with
    // the unconfigured electronic method is rejected.
    $product = purchasable();
    $session = sessionWithCart($product, 1);
    app()->detectEnvironment(fn (): string => 'local');
    try {
        expect(fn () => app(CheckoutService::class)->placeOrder(
            $session, checkoutPayload(['payment_method' => 'fake']), 'k-'.uniqid()
        ))->toThrow(ValidationException::class);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

// ---------- Admin ----------

it('order admin permissions: staff view/prepare only, owner/admin manage, audited', function (): void {
    enableSales();
    $product = purchasable();
    $session = sessionWithCart($product, 1);
    $order = app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k-'.uniqid())['order'];

    $staff = User::factory()->create(['role' => 'staff']);
    $admin = User::factory()->admin()->create();

    expect($staff->can('viewAny', Order::class))->toBeTrue()
        ->and($staff->can('view', $order))->toBeTrue()
        ->and($staff->can('prepare', $order))->toBeTrue()
        ->and($staff->can('manage', $order))->toBeFalse()
        ->and($staff->can('delete', $order))->toBeFalse()
        ->and($admin->can('manage', $order))->toBeTrue();

    $this->actingAs($staff)->get('/admin/orders')->assertOk();
    $this->actingAs($staff)->get("/admin/orders/{$order->id}")->assertOk();
    $this->actingAs($admin)->get("/admin/orders/{$order->id}")->assertOk();

    app(OrderService::class)->confirm($order, $admin);
    expect(AuditLog::query()->where('action', 'order.status_changed')->exists())->toBeTrue();
});

it('delivery dispatch ships then delivers and completes', function (): void {
    enableSales(['delivery_enabled' => true, 'delivery_fee' => '10.00']);
    $admin = User::factory()->admin()->create();
    $product = purchasable(['stock_quantity' => 2]);
    $session = sessionWithCart($product, 1);
    $order = app(CheckoutService::class)->placeOrder($session, checkoutPayload([
        'fulfillment_method' => 'delivery',
        'guest_address' => 'عنوان تجريبي',
    ]), 'k-'.uniqid())['order'];
    expect((string) $order->shipping_fee)->toBe('10.00');

    $orders = app(OrderService::class);
    $orders->confirm($order, $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    expect($order->fresh()->fulfillment_status)->toBe('shipped');
    $orders->deliver($order->fresh(), $admin);
    expect($order->fresh()->status)->toBe('completed')
        ->and($order->fresh()->fulfillment_status)->toBe('delivered');
});

it('a failure mid-transaction rolls back order, items and reservation', function (): void {
    enableSales();
    $a = purchasable(['stock_quantity' => 5]);
    $b = purchasable(['stock_quantity' => 5]);
    $session = sessionWithCart($a, 1);
    app(CartService::class)->add($session, $b, 1);

    $calls = 0;
    OrderItem::created(function () use (&$calls): void {
        $calls++;
        if ($calls === 2) {
            throw new RuntimeException('simulated mid-transaction failure');
        }
    });

    try {
        expect(fn () => app(CheckoutService::class)->placeOrder($session, checkoutPayload(), 'k-'.uniqid()))
            ->toThrow(RuntimeException::class);
    } finally {
        OrderItem::flushEventListeners();
    }

    expect(Order::query()->count())->toBe(0)
        ->and($a->fresh()->reserved_quantity)->toBe(0)
        ->and($b->fresh()->reserved_quantity)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('full fake payment HTTP flow shows guest token once and pays the order', function (): void {
    enableSales(['fake_payment_enabled' => true]);
    $product = purchasable(['stock_quantity' => 5]);
    $this->post('/cart', ['product_id' => $product->id, 'quantity' => 1]);

    $response = $this->post('/checkout', checkoutPayload(['payment_method' => 'fake']));
    $attempt = PaymentAttempt::query()->firstOrFail();
    $response->assertRedirect("/payments/fake/{$attempt->provider_reference}");
    $response->assertSessionHas('guest_token_once');

    $token = session('guest_token_once');
    expect($token)->toBeString()->and(strlen($token))->toBeGreaterThanOrEqual(43);

    $this->get("/payments/fake/{$attempt->provider_reference}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Payments/Fake')
            ->where('guestTokenOnce', $token));

    $order = Order::query()->firstOrFail();
    $this->post("/payments/fake/{$attempt->provider_reference}/callback", ['result' => 'success'])
        ->assertRedirect("/orders/{$order->public_reference}");
    expect($order->fresh()->payment_status)->toBe('paid');
});
