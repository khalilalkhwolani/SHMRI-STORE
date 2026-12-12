<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\StoreSettings;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Development/testing ONLY. Hard-blocked server-side in production at
 * every entry point (settings, initiate, callback).
 */
class FakePaymentProvider implements PaymentProvider
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function key(): string
    {
        return 'fake';
    }

    public function initiate(Order $order, ?string $amount = null): PaymentAttempt
    {
        $this->assertAllowed();

        return PaymentAttempt::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'method' => 'fake',
            'status' => 'pending',
            'amount' => $amount ?? $order->total,
            'currency' => $order->currency,
            'provider_reference' => 'FAKE-'.strtoupper(Str::random(16)),
            'payload_summary' => ['mode' => 'development_fake'],
        ]);
    }

    public function assertAllowed(): void
    {
        if (app()->environment('production') || ! $this->settings->fakePaymentEnabled()) {
            throw ValidationException::withMessages([
                'payment' => 'الدفع التجريبي غير متاح؛ هو للتطوير والاختبار فقط ومحجوب في الإنتاج.',
            ]);
        }
    }
}
