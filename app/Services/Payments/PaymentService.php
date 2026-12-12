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
 *
 * Multi-payment reconciliation: a successful callback whose amount equals
 * its attempt is reconciled against the order's remaining balance —
 * partial (order partially_paid), exact (paid), overpaid (paid + review
 * for the excess), or duplicate (already fully paid: recorded, flagged
 * for refund, order unchanged). Re-initiating the same
 * order/provider/amount inside the dedupe window returns the existing
 * pending attempt instead of creating an unintended duplicate.
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentProviderRegistry $providers,
        private readonly OrderService $orders,
        private readonly AuditLogger $audit,
        private readonly PaymentLedgerService $ledger,
    ) {}

    /**
     * Start (or reuse) a payment attempt. Default amount is the remaining
     * balance, so a partially paid order is completed by a second attempt
     * for the remainder. Returns null for manual methods and when the
     * order is already fully paid (no new attempt is created).
     */
    public function initiate(Order $order, ?string $amount = null): ?PaymentAttempt
    {
        if (! $this->providers->has((string) $order->payment_method)) {
            // Manual methods (cash on delivery / bank transfer) have no
            // registered provider: no attempt until an admin confirms
            // receipt; status stays unpaid.
            return null;
        }
        // Selection hard-blocks development-only providers in production.
        $provider = $this->providers->get((string) $order->payment_method);
        if ($provider instanceof FakePaymentProvider) {
            $provider->assertAllowed();
        }

        return DB::transaction(function () use ($order, $amount, $provider): ?PaymentAttempt {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $remainingMinor = Money::toMinor((string) $locked->total) - $this->receivedMinor($locked);
            if ($remainingMinor <= 0 || $locked->payment_status === 'paid') {
                return null; // already settled: never create another attempt
            }
            $amountMinor = $amount === null ? $remainingMinor : Money::toMinor($amount);
            if ($amountMinor < 1) {
                throw ValidationException::withMessages(['payment' => 'مبلغ محاولة الدفع غير صالح.']);
            }

            $windowMinutes = max(1, (int) config('store.payments.attempt_dedupe_window_minutes', 30));
            $pending = PaymentAttempt::query()
                ->where('order_id', $locked->id)
                ->where('provider', (string) $order->payment_method)
                ->where('status', 'pending')
                ->where('amount', Money::toDecimal($amountMinor))
                ->lockForUpdate()
                ->latest('id')
                ->first();
            if ($pending !== null) {
                if ($pending->created_at !== null && $pending->created_at->gt(now()->subMinutes($windowMinutes))) {
                    return $pending; // unintended duplicate: reuse, do not create
                }
                $pending->update(['status' => 'expired', 'processed_at' => now()]);
            }

            $attempt = $provider->initiate($locked, Money::toDecimal($amountMinor));
            if (in_array($locked->payment_status, ['unpaid', 'failed'], true)) {
                $this->orders->setPaymentStatus($locked, 'pending', null, 'بدء محاولة دفع');
                $locked->save();
            }

            return $attempt;
        });
    }

    /**
     * Handle a provider callback. Returns the attempt after processing.
     */
    public function handleCallback(string $provider, string $reference, string $amount, bool $succeeded): PaymentAttempt
    {
        if ($this->providers->has($provider)) {
            $selected = $this->providers->get($provider);
            if ($selected instanceof FakePaymentProvider) {
                $selected->assertAllowed();
            }
        }

        return DB::transaction(function () use ($provider, $reference, $amount, $succeeded): PaymentAttempt {
            // Consistent lock order everywhere: order row first, then the
            // attempt row (initiate() and OrderService lock the same way),
            // so concurrent initiate/callback/refund cannot deadlock.
            $known = PaymentAttempt::query()
                ->where('provider', $provider)
                ->where('provider_reference', $reference)
                ->first(['id', 'order_id']);
            if ($known === null) {
                throw ValidationException::withMessages(['payment' => 'محاولة دفع غير معروفة.']);
            }
            $order = Order::query()->lockForUpdate()->findOrFail($known->order_id);
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($known->id);

            // Duplicate callback: already processed, change nothing.
            if ($attempt->status !== 'pending') {
                return $attempt;
            }
            $amountMinor = Money::toMinor($amount);

            // Callback amount must equal the attempt amount; anything else
            // is a mismatch for admin review, never silently reconciled.
            if ($amountMinor !== Money::toMinor((string) $attempt->amount) || $amountMinor < 1) {
                $attempt->update([
                    'status' => 'mismatch',
                    'failure_reason' => 'مبلغ الدفع لا يطابق مبلغ محاولة الدفع.',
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

            $remainingMinor = Money::toMinor((string) $order->total) - $this->receivedMinor($order);

            // Duplicate payment: order already fully settled. Record it,
            // flag for refund review, change nothing else.
            if ($remainingMinor <= 0) {
                $attempt->update(['status' => 'duplicate', 'processed_at' => now()]);
                // The duplicate money is held: book it so the excess is
                // visible in the ledger and refundable through it.
                $this->ledger->bookProviderCollection($order, $attempt);
                $order->unsetRelation('paymentRecords');
                $order->needs_review = true;
                $order->review_reason = 'دفعة مكررة لطلب مدفوع بالكامل: مراجعة إدارية للاسترداد.';
                $order->save();
                $this->audit->log('payment.duplicate', $order, null, ['attempt_id' => $attempt->id]);

                return $attempt;
            }

            $isLate = in_array($order->status, ['cancelled', 'expired'], true)
                || $order->reservation_status !== 'active';

            if ($isLate) {
                $attempt->update(['status' => 'late', 'processed_at' => now()]);
                // Late money is held, never revives the order silently:
                // book it for explicit refund or accept-with-re-reserve.
                $this->ledger->bookProviderCollection($order, $attempt);
                $order->unsetRelation('paymentRecords');
                if (in_array($order->payment_status, ['unpaid', 'pending', 'failed'], true)) {
                    $this->orders->setPaymentStatus($order, 'paid_late_review', null, 'دفع وصل بعد انتهاء الحجز/إلغاء الطلب');
                }
                $order->needs_review = true;
                $order->review_reason = 'دفع متأخر بعد انتهاء الحجز: مراجعة إدارية للاسترداد أو القبول مع إعادة الحجز.';
                $order->save();
                $this->audit->log('payment.late', $order, null, ['attempt_id' => $attempt->id]);

                return $attempt;
            }

            if ($amountMinor < $remainingMinor) {
                // Partial payment: money received, remainder still due.
                $attempt->update(['status' => 'partial', 'processed_at' => now()]);
                $this->ledger->bookProviderCollection($order, $attempt);
                $order->unsetRelation('paymentRecords');
                if ($order->payment_status !== 'partially_paid') {
                    $this->orders->setPaymentStatus($order, 'partially_paid', null, 'استلام دفعة جزئية');
                }
                // Money is held: the reservation must not auto-expire.
                $order->reservation_expires_at = null;
                $order->save();
                $this->audit->log('payment.partial', $order, null, [
                    'attempt_id' => $attempt->id,
                    'remaining' => Money::toDecimal($remainingMinor - $amountMinor),
                ]);

                return $attempt;
            }

            $overpaid = $amountMinor > $remainingMinor;
            $attempt->update(['status' => $overpaid ? 'overpaid' : 'succeeded', 'processed_at' => now()]);
            $this->ledger->bookProviderCollection($order, $attempt);
            $order->unsetRelation('paymentRecords');
            if ($order->payment_status !== 'paid') {
                $this->orders->setPaymentStatus($order, 'paid', null, $overpaid ? 'نجاح الدفع مع زيادة' : 'نجاح الدفع');
            }
            if ($overpaid) {
                $order->needs_review = true;
                $order->review_reason = 'دفعة زائدة عن إجمالي الطلب بمقدار '
                    .Money::toDecimal($amountMinor - $remainingMinor).' ر.س: مراجعة إدارية لاسترداد الزيادة.';
            }
            // Paid orders keep their reservation until dispatch/cancel.
            $order->reservation_expires_at = null;
            $order->save();
            $this->audit->log($overpaid ? 'payment.overpaid' : 'payment.succeeded', $order, null, ['attempt_id' => $attempt->id]);

            return $attempt;
        });
    }

    /**
     * Net money held for the order from the collection ledger
     * (collections − refunds), in minor units. Manual COD/bank
     * collections and provider callbacks share this one balance.
     */
    private function receivedMinor(Order $order): int
    {
        $order->unsetRelation('paymentRecords');

        return $order->netCollectedMinor();
    }
}
