<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\GuestOrderAccess;
use App\Services\OrderService;
use App\Services\StoreSettings;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guest order tracking without accounts. The access token is submitted by
 * POST (never in a URL), verified against its stored hash, then carried
 * by a short-lived session grant. Failed attempts are rate limited and
 * error messages never reveal whether a reference exists.
 */
class GuestOrderController
{
    public function __construct(
        private readonly GuestOrderAccess $access,
        private readonly OrderService $orders,
        private readonly StoreSettings $settings,
    ) {}

    public function trackForm(): Response
    {
        return Inertia::render('Orders/Track');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:32'],
            'token' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $limiterKey = 'guest-order:'.$request->ip().':'.hash('sha256', $data['reference']);
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            return back()->withErrors(['token' => 'محاولات كثيرة؛ حاول بعد دقيقة.']);
        }

        $order = Order::query()->where('public_reference', $data['reference'])->first();
        if ($order === null || ! $this->access->verify($order, $data['token'], $data['phone'] ?? null)) {
            RateLimiter::hit($limiterKey, 60);

            return back()->withErrors(['token' => 'بيانات التتبع غير صحيحة أو منتهية.']);
        }

        RateLimiter::clear($limiterKey);
        $this->access->grantSession($request->session(), $order);

        return redirect()->route('orders.show', $order->public_reference);
    }

    /**
     * Access recovery when the guest lost the tracking token.
     *
     * The token itself can never be re-sent: only its hash is stored and
     * no notification provider is invented. A matching reference + phone
     * is NOT proof of ownership and grants nothing by itself — it only
     * flags the order for admin review (audit-logged, no phone/token in
     * the log). The admin verifies identity out-of-band and reissues a
     * fresh token from the panel, communicated through a verified
     * channel. The response is identical whether or not the order
     * exists, and attempts are rate limited.
     */
    public function requestRecovery(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:32'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $limiterKey = 'guest-recovery:'.$request->ip().':'.hash('sha256', $data['reference']);
        if (RateLimiter::tooManyAttempts($limiterKey, 3)) {
            return back()->with('success', 'استُلم طلبك. إن كانت البيانات مطابقة لطلب قائم فستتواصل معك إدارة المتجر بعد التحقق.');
        }
        RateLimiter::hit($limiterKey, 3600);

        $order = Order::query()->where('public_reference', $data['reference'])->first();
        if ($order !== null
            && GuestOrderAccess::normalizePhone($data['phone']) === GuestOrderAccess::normalizePhone($order->guest_phone)) {
            $order->forceFill([
                'needs_review' => true,
                'review_reason' => 'طلب استعادة وصول ضيف فقد رمز التتبع: تحقق من الهوية خارج النظام ثم أعد إصدار الرمز من اللوحة.',
            ])->save();
            app(AuditLogger::class)->log('order.guest_access_recovery_requested', $order, null, ['flagged_for_review' => true]);
        }

        return back()->with('success', 'استُلم طلبك. إن كانت البيانات مطابقة لطلب قائم فستتواصل معك إدارة المتجر بعد التحقق.');
    }

    public function show(Request $request, string $reference): Response
    {
        $order = $this->authorizedOrder($request, $reference);

        return Inertia::render('Orders/Show', [
            'order' => $this->present($order),
            'guestTokenOnce' => $request->session()->get('guest_token_once'),
        ]);
    }

    public function cancel(Request $request, string $reference): RedirectResponse
    {
        $order = $this->authorizedOrder($request, $reference);
        abort_unless($order->isCancellableByGuest(), 403);
        $this->orders->cancel($order, null, 'إلغاء من العميل قبل التأكيد');

        return back()->with('success', 'أُلغي الطلب وحُرّر حجزه.');
    }

    public function requestReturn(Request $request, string $reference): RedirectResponse
    {
        $order = $this->authorizedOrder($request, $reference);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $this->orders->requestReturn($order, $data['reason']);

        return back()->with('success', 'استُلم طلب الاسترجاع وسيُراجع من الإدارة.');
    }

    /**
     * Printable order document. Explicitly NOT a ZATCA e-invoice until
     * merchant tax data + integration are approved and activated.
     */
    public function invoice(Request $request, string $reference): HttpResponse
    {
        $order = $this->authorizedOrder($request, $reference);
        $settings = $this->settings->all();
        $invoiceReady = ! empty($settings['legal_name']) && ! empty($settings['tax_number']);

        return response()
            ->view('orders.invoice', [
                'order' => $order->load('items'),
                'settings' => $settings,
                'invoiceReady' => $invoiceReady,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function authorizedOrder(Request $request, string $reference): Order
    {
        $order = Order::query()->where('public_reference', $reference)->with('items')->first();
        abort_if($order === null, 403);

        // The grant is revalidated against the current token on every
        // request, so revoking/reissuing the token kills old sessions.
        $grant = $request->session()->get('guest_order_access.'.$reference);
        if (! $this->access->sessionGrantValid($grant, $order)) {
            $request->session()->forget('guest_order_access.'.$reference);
            abort(403);
        }

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Order $order): array
    {
        return [
            'reference' => $order->public_reference,
            'status' => $order->status,
            'statusLabel' => Order::STATUS_LABELS[$order->status] ?? $order->status,
            'paymentStatus' => $order->payment_status,
            'paymentLabel' => $order->paymentLabel(),
            'paymentMethodLabel' => $order->paymentMethodLabel(),
            'fulfillmentStatus' => $order->fulfillment_status,
            'fulfillmentLabel' => Order::FULFILLMENT_LABELS[$order->fulfillment_status] ?? $order->fulfillment_status,
            'returnStatus' => $order->return_status,
            'returnLabel' => Order::RETURN_LABELS[$order->return_status] ?? $order->return_status,
            'fulfillmentMethod' => $order->fulfillment_method,
            'shippingZone' => $order->shipping_zone,
            'guestName' => $order->guest_name,
            'subtotal' => (string) $order->subtotal,
            'shippingFee' => (string) $order->shipping_fee,
            'taxAmount' => (string) $order->tax_amount,
            'taxRatePercent' => $order->tax_rate_percent !== null ? (string) $order->tax_rate_percent : null,
            'pricesIncludeTax' => $order->prices_include_tax,
            'total' => (string) $order->total,
            'freeDeliveryApplied' => (bool) $order->free_delivery_applied,
            'deliveryTimeText' => $order->delivery_time_snapshot,
            // Server-computed from the collection ledger.
            'collectedAmount' => Money::toDecimal($order->collectedMinor()),
            'refundedAmount' => Money::toDecimal($order->refundedMinor()),
            'remainingAmount' => Money::toDecimal($order->remainingMinor()),
            'currency' => $order->currency,
            'createdAt' => $order->created_at?->toIso8601String(),
            'canCancel' => $order->isCancellableByGuest(),
            'canRequestReturn' => in_array($order->fulfillment_status, ['delivered', 'picked_up'], true)
                && in_array($order->return_status, ['none', 'rejected'], true),
            'items' => $order->items->map(fn ($item) => [
                'sku' => $item->sku,
                'name' => $item->name,
                'unitLabel' => $item->unit_label,
                'unitPrice' => (string) $item->unit_price,
                'quantity' => $item->quantity,
                'lineTotal' => (string) $item->line_total,
            ])->all(),
        ];
    }
}
