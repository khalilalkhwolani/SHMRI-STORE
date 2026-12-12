<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\OrderPaymentRecord;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OrderService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Collection/refund ledger (`order_payment_records`).
 *
 * Every amount received (COD cash, confirmed bank transfer, provider
 * callback) and every amount returned is an append-only row with amount,
 * method, reference, actor and time. The remaining balance is computed
 * from the ledger only — never from a status flag — so partial, exact,
 * overpaid and duplicate money are reconciled explicitly:
 * - partial: order `partially_paid`, remainder stays due;
 * - exact: order `paid`;
 * - overpaid: order `paid` + flagged for review of the excess;
 * - duplicate reference (same order/type/reference): rejected, so a
 *   repeated transfer notice is never booked twice;
 * - refund above the net amount held: rejected;
 * - refund on a live order re-opens the balance (`partially_paid`);
 *   refund on a cancelled/returned order closes toward `refunded`.
 *
 * Lock order is consistent everywhere: order row first, then attempts /
 * product rows in id order (see OrderService/PaymentService).
 */
class PaymentLedgerService
{
    /** Methods an admin may book manually (provider methods book via callback). */
    public const MANUAL_METHODS = ['cash_on_delivery', 'bank_transfer', 'cash'];

    public function __construct(
        private readonly OrderService $orders,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{collected: string, refunded: string, net: string, remaining: string, overpaid: string}
     */
    public function summary(Order $order): array
    {
        return [
            'collected' => Money::toDecimal($order->collectedMinor()),
            'refunded' => Money::toDecimal($order->refundedMinor()),
            'net' => Money::toDecimal($order->netCollectedMinor()),
            'remaining' => Money::toDecimal($order->remainingMinor()),
            'overpaid' => Money::toDecimal($order->overpaidMinor()),
        ];
    }

    /**
     * Book a manual collection (COD/bank transfer/cash) confirmed by an
     * admin. Rejects cancelled/expired orders (late money goes through
     * the late-payment review path, never silently revives an order).
     */
    public function recordCollection(
        Order $order,
        string $amount,
        string $method,
        ?string $reference = null,
        ?User $actor = null,
        ?string $note = null,
    ): OrderPaymentRecord {
        return DB::transaction(function () use ($order, $amount, $method, $reference, $actor, $note): OrderPaymentRecord {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($locked->status, ['cancelled', 'expired'], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'لا يمكن تسجيل تحصيل لطلب ملغي/منتهٍ؛ عالجه كدفع متأخر للمراجعة.',
                ]);
            }
            if (! in_array($method, self::MANUAL_METHODS, true)) {
                throw ValidationException::withMessages(['method' => 'طريقة تحصيل غير صالحة للتسجيل اليدوي.']);
            }
            $record = $this->book($locked, 'collection', $amount, $method, $reference, $actor, $note);
            $this->reconcileAfterCollection($locked, $actor);
            $locked->save();
            $this->audit->log('payment.collection_recorded', $locked, null, [
                'record_id' => $record->id, 'amount' => $amount, 'method' => $method,
                'reference' => $reference, 'remaining' => Money::toDecimal($locked->remainingMinor()),
            ], $actor);

            return $record;
        });
    }

    /**
     * Book a refund actually paid back to the customer. Never exceeds
     * the net amount held for the order.
     */
    public function recordRefund(
        Order $order,
        string $amount,
        string $method,
        ?string $reference = null,
        ?User $actor = null,
        ?string $note = null,
    ): OrderPaymentRecord {
        return DB::transaction(function () use ($order, $amount, $method, $reference, $actor, $note): OrderPaymentRecord {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $amountMinor = Money::toMinor($amount);
            if ($amountMinor < 1) {
                throw ValidationException::withMessages(['amount' => 'مبلغ الاسترداد غير صالح.']);
            }
            if ($amountMinor > $locked->netCollectedMinor()) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ الاسترداد يتجاوز صافي المحصّل للطلب ('
                        .Money::toDecimal(max(0, $locked->netCollectedMinor())).' ر.س).',
                ]);
            }
            $record = $this->book($locked, 'refund', $amount, $method, $reference, $actor, $note);
            $this->reconcileAfterRefund($locked, $actor);
            $locked->save();
            $this->audit->log('payment.refund_recorded', $locked, null, [
                'record_id' => $record->id, 'amount' => $amount, 'method' => $method,
                'reference' => $reference, 'remaining' => Money::toDecimal($locked->remainingMinor()),
            ], $actor);

            return $record;
        });
    }

    /**
     * Book provider money inside PaymentService's transaction (order row
     * already locked). Used for succeeded/partial/overpaid callbacks and
     * for late/duplicate money, which is held and must be refundable
     * through the same ledger. Status reconciliation stays with the
     * caller for late/duplicate review states.
     */
    public function bookProviderCollection(Order $lockedOrder, PaymentAttempt $attempt): OrderPaymentRecord
    {
        return OrderPaymentRecord::query()->firstOrCreate(
            ['payment_attempt_id' => $attempt->id],
            [
                'order_id' => $lockedOrder->id,
                'user_id' => null,
                'type' => 'collection',
                'method' => $attempt->provider,
                'amount' => (string) $attempt->amount,
                'reference' => $attempt->provider_reference,
                'note' => 'تحصيل عبر مزود الدفع (محاولة #'.$attempt->id.')',
                'recorded_at' => now(),
            ],
        );
    }

    private function book(
        Order $locked,
        string $type,
        string $amount,
        string $method,
        ?string $reference,
        ?User $actor,
        ?string $note,
    ): OrderPaymentRecord {
        if (! preg_match('/^\d+(\.\d{1,2})?$/', trim($amount))) {
            throw ValidationException::withMessages(['amount' => 'المبلغ غير صالح (رقم بمنزلتين عشريتين كحد أقصى).']);
        }
        $amountMinor = Money::toMinor($amount);
        if ($amountMinor < 1) {
            throw ValidationException::withMessages(['amount' => 'المبلغ غير صالح.']);
        }
        $reference = $reference !== null && trim($reference) !== '' ? trim($reference) : null;
        if ($reference !== null && OrderPaymentRecord::query()
            ->where('order_id', $locked->id)->where('type', $type)
            ->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages([
                'reference' => 'هذا المرجع مسجل مسبقًا لهذا الطلب؛ لم يُسجَّل المبلغ مرتين.',
            ]);
        }

        return OrderPaymentRecord::query()->create([
            'order_id' => $locked->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'method' => $method,
            'amount' => Money::toDecimal($amountMinor),
            'reference' => $reference,
            'note' => $note !== null ? mb_substr($note, 0, 190) : null,
            'recorded_at' => now(),
        ]);
    }

    private function reconcileAfterCollection(Order $locked, ?User $actor): void
    {
        $locked->unsetRelation('paymentRecords');
        $net = $locked->netCollectedMinor();
        $total = Money::toMinor((string) $locked->total);
        if ($net >= $total) {
            if ($locked->payment_status !== 'paid') {
                $this->orders->setPaymentStatus($locked, 'paid', $actor, 'اكتمل التحصيل في سجل التحصيل');
            }
            if ($net > $total) {
                $locked->needs_review = true;
                $locked->review_reason = 'تحصيل زائد عن إجمالي الطلب بمقدار '
                    .Money::toDecimal($net - $total).' ر.س: مراجعة إدارية لاسترداد الزيادة.';
            }
        } elseif ($net > 0 && $locked->payment_status !== 'partially_paid') {
            $this->orders->setPaymentStatus($locked, 'partially_paid', $actor, 'تحصيل جزئي — باقٍ مستحق');
        }
        // Money is held: the reservation must not auto-expire.
        $locked->reservation_expires_at = null;
    }

    private function reconcileAfterRefund(Order $locked, ?User $actor): void
    {
        $locked->unsetRelation('paymentRecords');
        $net = $locked->netCollectedMinor();
        $total = Money::toMinor((string) $locked->total);
        $orderClosed = in_array($locked->status, ['cancelled', 'expired'], true)
            || $locked->fulfillment_status === 'returned_to_warehouse'
            || $locked->return_status === 'received';

        if ($net <= 0) {
            $target = 'refunded';
        } elseif ($orderClosed) {
            $target = $net >= $total ? 'refund_pending' : 'partially_refunded';
        } elseif ($net >= $total) {
            $target = 'paid';
        } else {
            // Live order, part returned: the balance is due again.
            $target = 'partially_paid';
        }

        if ($locked->payment_status !== $target) {
            $this->orders->setPaymentStatus($locked, $target, $actor, 'استرداد مسجل في سجل التحصيل');
        }
        if ($target === 'refunded') {
            $locked->needs_review = false;
            $locked->review_reason = null;
            if ($locked->return_status === 'received') {
                $locked->return_status = 'closed';
            }
        }
    }
}
