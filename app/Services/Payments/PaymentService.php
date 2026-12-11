<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\AuditLogger;
use App\Services\OrderService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payment attempts + callback handling shared by providers.
 * Duplicate callbacks are idempotent, amount mismatches are flagged for
 * review (never marked paid), and late payments after reservation expiry
 * go to paid_late_review instead of silently reviving the order.
 */
class PaymentService
{
    public function __construct(
        private readonly FakePaymentProvider $fake,
        private readonly OrderService $orders,
        private readonly AuditLogger $audit,
    ) {}

    public function initiate(Order $order): ?PaymentAttempt
    {
        if ($order->payment_method === 'fake') {
            $attempt = $this->fake->initiate($order);
            DB::transaction(function () use ($order): void {
                $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
                if (in_array($locked->payment_status, ['unpaid', 'failed'], true)) {
                    $this->orders->setPaymentStatus($locked, 'pending', null, 'بدء محاولة دفع تجريبية');
                    $locked->save();
                }
            });

            return $attempt;
        }

        // Manual methods (cash on delivery / bank transfer): no provider
        // attempt until an admin confirms receipt; status stays unpaid.
        return null;
    }

    /**
     * Handle a provider callback. Returns the attempt after processing.
     */
    public function handleCallback(string $provider, string $reference, string $amount, bool $succeeded): PaymentAttempt
    {
        if ($provider === 'fake') {
            $this->fake->assertAllowed();
        }

        return DB::transaction(function () use ($provider, $reference, $amount, $succeeded): PaymentAttempt {
            $attempt = PaymentAttempt::query()
                ->where('provider', $provider)
                ->where('provider_reference', $reference)
                ->lockForUpdate()
                ->first();
            if ($attempt === null) {
                throw ValidationException::withMessages(['payment' => 'محاولة دفع غير معروفة.']);
            }

            // Duplicate callback: already processed, change nothing.
            if ($attempt->status !== 'pending') {
                return $attempt;
            }

            $order = Order::query()->lockForUpdate()->findOrFail($attempt->order_id);

            if (Money::toMinor($amount) !== Money::toMinor((string) $attempt->amount)
                || Money::toMinor($amount) !== Money::toMinor((string) $order->total)) {
                $attempt->update([
                    'status' => 'mismatch',
                    'failure_reason' => 'مبلغ الدفع لا يطابق إجمالي الطلب.',
                    'processed_at' => now(),
                ]);
                $order->needs_review = true;
                $order->review_reason = 'دفعة بمبلغ غير مطابق تحتاج مراجعة إدارية.';
                $order->save();
                $this->audit->log('payment.amount_mismatch', $order, null, ['attempt_id' => $attempt->id]);

                return $attempt;
            }

            if (! $succeeded) {
                $attempt->update(['status' => 'failed', 'failure_reason' => 'رفض/فشل من مزود الدفع.', 'processed_at' => now()]);
                if (in_array($order->payment_status, ['pending', 'unpaid'], true)) {
                    $this->orders->setPaymentStatus($order, 'failed', null, 'فشل محاولة الدفع');
                    $order->save();
                }
                $this->audit->log('payment.failed', $order, null, ['attempt_id' => $attempt->id]);

                return $attempt;
            }

            $isLate = in_array($order->status, ['cancelled', 'expired'], true)
                || $order->reservation_status !== 'active';

            if ($isLate) {
                $attempt->update(['status' => 'late', 'processed_at' => now()]);
                if (in_array($order->payment_status, ['unpaid', 'pending', 'failed'], true)) {
                    $this->orders->setPaymentStatus($order, 'paid_late_review', null, 'دفع وصل بعد انتهاء الحجز/إلغاء الطلب');
                }
                $order->needs_review = true;
                $order->review_reason = 'دفع متأخر بعد انتهاء الحجز: مراجعة إدارية للاسترداد أو القبول مع إعادة الحجز.';
                $order->save();
                $this->audit->log('payment.late', $order, null, ['attempt_id' => $attempt->id]);

                return $attempt;
            }

            $attempt->update(['status' => 'succeeded', 'processed_at' => now()]);
            if ($order->payment_status !== 'paid') {
                $this->orders->setPaymentStatus($order, 'paid', null, 'نجاح الدفع');
            }
            // Paid orders keep their reservation until dispatch/cancel.
            $order->reservation_expires_at = null;
            $order->save();
            $this->audit->log('payment.succeeded', $order, null, ['attempt_id' => $attempt->id]);

            return $attempt;
        });
    }
}
