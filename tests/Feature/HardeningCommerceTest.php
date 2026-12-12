<?php

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function hcEnableSales(array $extra = []): void
{
    app(StoreSettings::class)->update(array_merge([
        'mode' => 'sales',
        'sales_enabled' => true,
        'pickup_enabled' => true,
        'cod_enabled' => true,
    ], $extra));
}

function hcProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'price_type' => 'fixed',
        'price' => '100.00',
        'stock_quantity' => 10,
    ], $attributes));
}

function hcPayload(array $overrides = []): array
{
    return array_merge([
        'guest_name' => 'عميل تجريبي',
        'guest_phone' => '0501234567',
        'guest_email' => 'guest@example.test',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], $overrides);
}

function hcSession(Product $product, int $quantity = 1): Store
{
    $session = new Store('hc-'.uniqid(), new ArraySessionHandler(120));
    $session->start();
    app(CartService::class)->add($session, $product, $quantity);

    return $session;
}

// ---------- 1. No stock issue for unconfirmed / unpaid-prepaid orders ----------

it('hardening 1: dispatch is rejected before confirmation, allowed after for COD', function (): void {
    hcEnableSales();
    $admin = User::factory()->admin()->create();
    $product = hcProduct(['stock_quantity' => 4]);
    $order = app(CheckoutService::class)->placeOrder(hcSession($product, 2), hcPayload(), 'hc1-'.uniqid())['order'];
    $orders = app(OrderService::class);

    $orders->prepare($order, $admin);
    // Pending (unconfirmed) + unpaid: goods must not leave, stock not issued.
    expect(fn () => $orders->dispatch($order->fresh(), $admin))->toThrow(ValidationException::class);
    expect($product->fresh()->stock_quantity)->toBe(4)
        ->and($product->fresh()->reserved_quantity)->toBe(2)
        ->and(StockMovement::query()->where('type', 'issue')->count())->toBe(0);

    // Confirmed COD order may dispatch unpaid (collected at receipt).
    $orders->confirm($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    expect($product->fresh()->stock_quantity)->toBe(2)
        ->and($order->fresh()->fulfillment_status)->toBe('picked_up');
});

it('hardening 1: prepaid methods require full payment before dispatch', function (): void {
    hcEnableSales(['fake_payment_enabled' => true, 'bank_transfer_enabled' => true]);
    $admin = User::factory()->admin()->create();
    $product = hcProduct(['stock_quantity' => 5]);
    $orders = app(OrderService::class);
    $payments = app(PaymentService::class);

    // Bank transfer: confirmed but unpaid -> rejected; paid manually -> allowed.
    $bankOrder = app(CheckoutService::class)->placeOrder(
        hcSession($product, 1), hcPayload(['payment_method' => 'bank_transfer']), 'hc1b-'.uniqid()
    )['order'];
    $orders->confirm($bankOrder, $admin);
    $orders->prepare($bankOrder->fresh(), $admin);
    expect(fn () => $orders->dispatch($bankOrder->fresh(), $admin))->toThrow(ValidationException::class);
    $orders->markPaidManually($bankOrder->fresh(), $admin);
    $orders->dispatch($bankOrder->fresh(), $admin);
    expect($bankOrder->fresh()->fulfillment_status)->toBe('picked_up');

    // Provider (fake): unpaid and partially paid both rejected; full payment allowed.
    $fakeOrder = app(CheckoutService::class)->placeOrder(
        hcSession($product, 1), hcPayload(['payment_method' => 'fake']), 'hc1c-'.uniqid()
    )['order'];
    $orders->confirm($fakeOrder, $admin);
    $orders->prepare($fakeOrder->fresh(), $admin);
    expect(fn () => $orders->dispatch($fakeOrder->fresh(), $admin))->toThrow(ValidationException::class);

    $partial = $payments->initiate($fakeOrder->fresh(), '40.00');
    $payments->handleCallback('fake', $partial->provider_reference, '40.00', true);
    expect($fakeOrder->fresh()->payment_status)->toBe('partially_paid');
    expect(fn () => $orders->dispatch($fakeOrder->fresh(), $admin))->toThrow(ValidationException::class);

    $rest = $payments->initiate($fakeOrder->fresh());
    $payments->handleCallback('fake', $rest->provider_reference, (string) $rest->amount, true);
    expect($fakeOrder->fresh()->payment_status)->toBe('paid');
    $orders->dispatch($fakeOrder->fresh(), $admin);
    expect($fakeOrder->fresh()->fulfillment_status)->toBe('picked_up');
});

// ---------- 2. Damaged returns never restock ----------

it('hardening 2: damaged return units are documented and never restocked, sound units are', function (): void {
    hcEnableSales();
    $admin = User::factory()->admin()->create();
    $product = hcProduct(['stock_quantity' => 10]);
    $order = app(CheckoutService::class)->placeOrder(hcSession($product, 3), hcPayload(), 'hc2-'.uniqid())['order'];
    $orders = app(OrderService::class);
    $orders->markPaidManually($order, $admin);
    $orders->confirm($order->fresh(), $admin);
    $orders->prepare($order->fresh(), $admin);
    $orders->dispatch($order->fresh(), $admin);
    $orders->completePickup($order->fresh(), $admin);
    expect($product->fresh()->stock_quantity)->toBe(7);

    $orders->requestReturn($order->fresh(), 'وصل تالفًا جزئيًا');
    $orders->decideReturn($order->fresh(), true, $admin);

    // Damaged quantity beyond the ordered quantity is rejected, nothing moves.
    expect(fn () => $orders->receiveReturn($order->fresh(), $admin, [$product->id => 4]))
        ->toThrow(ValidationException::class);
    expect($product->fresh()->stock_quantity)->toBe(7);

    // 2 sound + 1 damaged: only the sound units return to sellable stock.
    $orders->receiveReturn($order->fresh(), $admin, [$product->id => 1]);
    expect($product->fresh()->stock_quantity)->toBe(9)
        ->and($order->fresh()->payment_status)->toBe('refund_pending');

    $restock = StockMovement::query()->where('type', 'return')->sole();
    expect($restock->quantity_delta)->toBe(2)->and($restock->damaged_quantity)->toBe(0);
    $damaged = StockMovement::query()->where('type', 'return_damaged')->sole();
    expect($damaged->quantity_delta)->toBe(0)
        ->and($damaged->reserved_delta)->toBe(0)
        ->and($damaged->damaged_quantity)->toBe(1)
        ->and($damaged->order_id)->toBe($order->id);
});

// ---------- 4. Price/total re-validated inside the transaction ----------

it('hardening 4: a price change between approval and the locked transaction rejects the order', function (): void {
    hcEnableSales();
    $product = hcProduct(['stock_quantity' => 5]);
    $session = hcSession($product, 1);

    // Simulate the race: the price changes in the DB right after the
    // pre-transaction cart check read it, before rows are locked.
    $changed = false;
    Product::retrieved(function (Product $retrieved) use ($product, &$changed): void {
        if (! $changed && $retrieved->id === $product->id) {
            $changed = true;
            DB::table('products')->where('id', $product->id)->update(['price' => '120.00']);
        }
    });

    try {
        expect(fn () => app(CheckoutService::class)->placeOrder($session, hcPayload(), 'hc4-'.uniqid()))
            ->toThrow(ValidationException::class);
    } finally {
        Product::flushEventListeners();
    }

    expect($changed)->toBeTrue()
        ->and(Order::query()->count())->toBe(0)
        ->and($product->fresh()->reserved_quantity)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

// ---------- 5. Idempotency fingerprint + retry after cart clear ----------

it('hardening 5: retry with the same key after the cart was cleared returns the original order', function (): void {
    hcEnableSales();
    $product = hcProduct(['stock_quantity' => 5]);
    $key = 'hc5-'.uniqid();
    $session = hcSession($product, 2);

    $first = app(CheckoutService::class)->placeOrder($session, hcPayload(), $key);
    expect($first['duplicate'])->toBeFalse()
        ->and(app(CartService::class)->raw($session))->toBe([]);

    // Same session + key + data, empty cart: original order, no duplicate.
    $retry = app(CheckoutService::class)->placeOrder($session, hcPayload(), $key);
    expect($retry['duplicate'])->toBeTrue()
        ->and($retry['order']->id)->toBe($first['order']->id)
        ->and(Order::query()->count())->toBe(1)
        ->and($product->fresh()->reserved_quantity)->toBe(2);

    // Same key but different guest data with an empty cart: conflict.
    expect(fn () => app(CheckoutService::class)->placeOrder(
        $session, hcPayload(['guest_name' => 'شخص آخر']), $key
    ))->toThrow(ValidationException::class);
    expect(Order::query()->count())->toBe(1);
});

it('hardening 5: fingerprint covers guest data and seen prices, not only lines and phone', function (): void {
    hcEnableSales(['bank_transfer_enabled' => true]);
    $product = hcProduct(['stock_quantity' => 5]);
    $key = 'hc5b-'.uniqid();
    $session = hcSession($product, 1);
    $first = app(CheckoutService::class)->placeOrder($session, hcPayload(), $key);

    // Rebuilt identical cart, but a different name/address: conflict.
    app(CartService::class)->add($session, $product->fresh(), 1);
    expect(fn () => app(CheckoutService::class)->placeOrder(
        $session, hcPayload(['guest_address' => 'عنوان مختلف']), $key
    ))->toThrow(ValidationException::class);

    // Different payment method with the same cart: conflict.
    expect(fn () => app(CheckoutService::class)->placeOrder(
        $session, hcPayload(['payment_method' => 'bank_transfer']), $key
    ))->toThrow(ValidationException::class);

    // Same everything but the price the customer saw has changed: conflict.
    $product->update(['price' => '110.00']);
    app(CartService::class)->clear($session);
    app(CartService::class)->add($session, $product->fresh(), 1);
    expect(fn () => app(CheckoutService::class)->placeOrder($session, hcPayload(), $key))
        ->toThrow(ValidationException::class);

    expect(Order::query()->count())->toBe(1)
        ->and($first['order']->fresh()->total)->toBe('100.00');
});

// ---------- 6. Payment attempt dedupe + reconciliation ----------

it('hardening 6: re-initiating the same attempt reuses it, stale pending expires, paid orders get no new attempt', function (): void {
    hcEnableSales(['fake_payment_enabled' => true]);
    $product = hcProduct(['stock_quantity' => 5]);
    $order = app(CheckoutService::class)->placeOrder(
        hcSession($product, 1), hcPayload(['payment_method' => 'fake']), 'hc6-'.uniqid()
    )['order'];
    $payments = app(PaymentService::class);

    $first = $payments->initiate($order);
    $again = $payments->initiate($order->fresh());
    expect($again->id)->toBe($first->id)
        ->and(PaymentAttempt::query()->where('order_id', $order->id)->count())->toBe(1);

    // A pending attempt older than the dedupe window is expired, not reused.
    DB::table('payment_attempts')->where('id', $first->id)->update(['created_at' => now()->subHours(2)]);
    $fresh = $payments->initiate($order->fresh());
    expect($fresh->id)->not->toBe($first->id)
        ->and($first->fresh()->status)->toBe('expired');

    $payments->handleCallback('fake', $fresh->provider_reference, (string) $fresh->amount, true);
    expect($order->fresh()->payment_status)->toBe('paid');
    // Fully paid: no further attempt is created.
    expect($payments->initiate($order->fresh()))->toBeNull()
        ->and(PaymentAttempt::query()->where('order_id', $order->id)->count())->toBe(2);
});

it('hardening 6: partial payment then remainder completes the order', function (): void {
    hcEnableSales(['fake_payment_enabled' => true]);
    $product = hcProduct(['stock_quantity' => 5]);
    $order = app(CheckoutService::class)->placeOrder(
        hcSession($product, 1), hcPayload(['payment_method' => 'fake']), 'hc6b-'.uniqid()
    )['order'];
    $payments = app(PaymentService::class);

    $partial = $payments->initiate($order, '40.00');
    $processed = $payments->handleCallback('fake', $partial->provider_reference, '40.00', true);
    expect($processed->status)->toBe('partial')
        ->and($order->fresh()->payment_status)->toBe('partially_paid')
        ->and($order->fresh()->reservation_expires_at)->toBeNull();

    // Default next attempt is exactly the remaining balance.
    $rest = $payments->initiate($order->fresh());
    expect((string) $rest->amount)->toBe('60.00');
    $processed = $payments->handleCallback('fake', $rest->provider_reference, '60.00', true);
    expect($processed->status)->toBe('succeeded')
        ->and($order->fresh()->payment_status)->toBe('paid');
});

it('hardening 6: overpayment settles the order and flags the excess for review', function (): void {
    hcEnableSales(['fake_payment_enabled' => true]);
    $product = hcProduct(['stock_quantity' => 5]);
    $order = app(CheckoutService::class)->placeOrder(
        hcSession($product, 1), hcPayload(['payment_method' => 'fake']), 'hc6c-'.uniqid()
    )['order'];
    $payments = app(PaymentService::class);

    $attempt = $payments->initiate($order, '130.00');
    $processed = $payments->handleCallback('fake', $attempt->provider_reference, '130.00', true);
    expect($processed->status)->toBe('overpaid')
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->needs_review)->toBeTrue();
});

it('hardening 6: a second payment for a settled order is recorded as duplicate, not applied', function (): void {
    hcEnableSales(['fake_payment_enabled' => true]);
    $product = hcProduct(['stock_quantity' => 5]);
    $order = app(CheckoutService::class)->placeOrder(
        hcSession($product, 1), hcPayload(['payment_method' => 'fake']), 'hc6d-'.uniqid()
    )['order'];
    $payments = app(PaymentService::class);

    // Two provider sessions (different amounts, so not deduped into one).
    $main = $payments->initiate($order, '100.00');
    $second = $payments->initiate($order->fresh(), '50.00');
    $payments->handleCallback('fake', $main->provider_reference, '100.00', true);
    expect($order->fresh()->payment_status)->toBe('paid');

    $processed = $payments->handleCallback('fake', $second->provider_reference, '50.00', true);
    expect($processed->status)->toBe('duplicate')
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->needs_review)->toBeTrue();
});
