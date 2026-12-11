<?php

namespace App\Http\Controllers\Storefront;

use App\Models\PaymentAttempt;
use App\Services\Payments\FakePaymentProvider;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Development-only fake payment page. Hard-blocked in production by
 * FakePaymentProvider::assertAllowed() on every entry point.
 */
class FakePaymentController
{
    public function __construct(
        private readonly FakePaymentProvider $fake,
        private readonly PaymentService $payments,
    ) {}

    public function show(Request $request, string $reference): Response
    {
        $this->fake->assertAllowed();
        $attempt = PaymentAttempt::query()
            ->where('provider', 'fake')
            ->where('provider_reference', $reference)
            ->with('order')
            ->firstOrFail();

        return Inertia::render('Payments/Fake', [
            'attempt' => [
                'reference' => $attempt->provider_reference,
                'amount' => (string) $attempt->amount,
                'currency' => $attempt->currency,
                'status' => $attempt->status,
                'orderReference' => $attempt->order->public_reference,
            ],
            'guestTokenOnce' => $request->session()->get('guest_token_once'),
        ]);
    }

    public function callback(Request $request, string $reference): RedirectResponse
    {
        $this->fake->assertAllowed();
        $data = $request->validate([
            'result' => ['required', 'in:success,failure'],
            'amount' => ['nullable', 'string', 'max:20'],
        ]);
        $attempt = PaymentAttempt::query()
            ->where('provider', 'fake')
            ->where('provider_reference', $reference)
            ->with('order')
            ->firstOrFail();

        $processed = $this->payments->handleCallback(
            'fake',
            $reference,
            $data['amount'] ?? (string) $attempt->amount,
            $data['result'] === 'success',
        );

        $request->session()->put(
            'guest_order_access.'.$attempt->order->public_reference,
            now()->addHours(2)->timestamp,
        );

        return redirect()->route('orders.show', $attempt->order->public_reference)
            ->with('success', $processed->status === 'succeeded'
                ? 'تم الدفع التجريبي بنجاح.'
                : 'لم يكتمل الدفع التجريبي؛ راجع حالة الطلب.')
            ->with('guest_token_once', $request->session()->get('guest_token_once'));
    }
}
