<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Requests\CheckoutRequest;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\GuestOrderAccess;
use App\Services\Payments\PaymentService;
use App\Services\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly CartService $cart,
        private readonly CheckoutService $checkout,
        private readonly PaymentService $payments,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        abort_unless($this->settings->salesEnabled(), 404);
        $detailed = $this->cart->detailed($request->session());
        if ($detailed['lines'] === []) {
            return redirect()->route('cart.index')->with('error', 'السلة فارغة.');
        }

        $pickup = (bool) $this->settings->get('pickup_enabled', false);
        $delivery = (bool) $this->settings->get('delivery_enabled', false);
        $defaultMethod = $pickup ? 'pickup' : 'delivery';

        return Inertia::render('Checkout/Index', [
            'cart' => $detailed,
            'quote' => $this->checkout->quote($request->session(), $defaultMethod, null),
            'fulfillment' => [
                'pickupEnabled' => $pickup,
                'deliveryEnabled' => $delivery,
                'deliveryFee' => $this->settings->get('delivery_fee'),
                'zones' => $this->settings->shippingZones(),
                'deliveryTimeText' => $this->settings->get('delivery_time_text'),
            ],
            'paymentMethods' => $this->settings->paymentMethods(),
            'policyText' => $this->settings->get('checkout_policy_text'),
            'idempotencyKey' => Str::random(40),
        ]);
    }

    public function store(CheckoutRequest $request): RedirectResponse
    {
        abort_unless($this->settings->salesEnabled(), 404);

        $result = $this->checkout->placeOrder(
            $request->session(),
            $request->validated(),
            (string) $request->input('idempotency_key'),
        );
        $order = $result['order'];

        // Session grant for the confirmation/order page (token shown once).
        app(GuestOrderAccess::class)->grantSession($request->session(), $order);

        if ($order->payment_method === 'fake' && $order->payment_status !== 'paid') {
            $attempt = $this->payments->initiate($order);
            if ($attempt !== null) {
                return redirect()->route('payments.fake.show', $attempt->provider_reference)
                    ->with('guest_token_once', $result['guest_token']);
            }
        }

        return redirect()->route('orders.show', $order->public_reference)
            ->with('success', 'تم استلام طلبك بنجاح.')
            ->with('guest_token_once', $result['guest_token']);
    }
}
