<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\PaymentLedgerService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Order lifecycle with separate status/payment/fulfillment/return state
 * machines. Every transition is conditional on the current state inside a
 * transaction that locks the order row first, then product rows in
 * ascending id order (consistent lock order, no double release/issue).
 */
class OrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit,
    ) {}

    public function confirm(Order $order, ?User $actor = null): Order
    {
        return $this->transition($order, 'status', 'confirmed', $actor, function (Order $locked): void {
            $locked->confirmed_at = now();
            // Confirmed orders no longer auto-expire their reservation.
            $locked->reservation_expires_at = null;
        });
    }

    public function cancel(Order $order, ?User $actor = null, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('status', $locked->status, 'cancelled', Order::STATUS_TRANSITIONS);
            if ($locked->fulfillment_status !== 'unfulfilled' && $locked->fulfillment_status !== 'preparing') {
                throw ValidationException::withMessages(['status' => 'لا يمكن إلغاء طلب خرجت بضاعته؛ استخدم مسار الاسترجاع.']);
            }
            $this->releaseReservation($locked, $actor, 'تحرير حجز عند إلغاء الطلب');
            $from = $locked->status;
            $locked->status = 'cancelled';
            $locked->cancelled_at = now();
            $locked->cancellation_reason = $reason;
            $locked->unsetRelation('paymentRecords');
            if ($locked->netCollectedMinor() > 0
                && in_array($locked->payment_status, ['paid', 'partially_paid'], true)) {
                $this->setPaymentStatus($locked, 'refund_pending', $actor, 'إلغاء طلب مدفوع كليًا/جزئيًا');
            }
            $locked->save();
            $this->record($locked, 'status', $from, 'cancelled', $actor, $reason);
            $this->audit->log('order.cancelled', $locked, ['status' => $from], ['status' => 'cancelled', 'reason' => $reason], $actor);

            return $locked;
        });
    }

    /** Atomic reservation expiry for unconfirmed/unpaid orders. */
    public function expireReservation(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $locked = $this->lockOrder($order);
            if ($locked->reservation_status !== 'active'
                || $locked->status !== 'pending'
                || in_array($locked->payment_status, ['paid', 'partially_paid'], true)
                || $locked->reservation_expires_at === null
                || $locked->reservation_expires_at->isFuture()) {
                return false;
            }
            $this->releaseReservation($locked, null, 'تحرير حجز لانتهاء مهلة الحجز', expired: true);
            $from = $locked->status;
            $locked->status = 'expired';
            $locked->cancelled_at = now();
            $locked->cancellation_reason = 'انتهت مهلة حجز المخزون دون تأكيد/دفع.';
            $locked->save();
            $this->record($locked, 'status', $from, 'expired', null, 'انتهاء مهلة الحجز');
            $this->audit->log('order.reservation_expired', $locked, ['status' => $from], ['status' => 'expired']);

            return true;
        });
    }

    public function prepare(Order $order, ?User $actor = null): Order
    {
        return $this->transition($order, 'fulfillment_status', 'preparing', $actor, function (Order $locked): void {
            if (! in_array($locked->status, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages(['status' => 'لا يمكن تجهيز طلب غير قائم.']);
            }
        });
    }

    /** Goods leave the store: stock is issued exactly once here. */
    public function dispatch(Order $order, ?User $actor = null): Order
    {
        $target = $order->fulfillment_method === 'pickup' ? 'picked_up' : 'shipped';

        return DB::transaction(function () use ($order, $actor, $target): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('fulfillment_status', $locked->fulfillment_status, $target, Order::FULFILLMENT_TRANSITIONS);
            $this->assertDispatchAllowed($locked);
            if ($locked->reservation_status !== 'active' || $locked->issued_at !== null) {
                throw ValidationException::withMessages(['stock' => 'لا يوجد حجز نشط لصرفه لهذا الطلب.']);
            }
            foreach ($this->lockedProductsFor($locked) as $productId => $product) {
                $quantity = $this->itemQuantity($locked, $productId);
                if ($quantity > 0) {
                    $this->inventory->issueForOrder($product, $quantity, $locked, $actor?->id);
                }
            }
            $from = $locked->fulfillment_status;
            $locked->fulfillment_status = $target;
            $locked->reservation_status = 'issued';
            $locked->issued_at = now();
            $locked->save();
            $this->record($locked, 'fulfillment_status', $from, $target, $actor, 'خروج البضاعة وصرف المخزون');
            $this->audit->log('order.dispatched', $locked, ['fulfillment_status' => $from], ['fulfillment_status' => $target], $actor);

            return $locked;
        });
    }

    public function deliver(Order $order, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('fulfillment_status', $locked->fulfillment_status, 'delivered', Order::FULFILLMENT_TRANSITIONS);
            $from = $locked->fulfillment_status;
            $locked->fulfillment_status = 'delivered';
            if ($locked->status === 'confirmed') {
                $locked->status = 'completed';
                $this->record($locked, 'status', 'confirmed', 'completed', $actor, 'اكتمل التوصيل');
            }
            $locked->save();
            $this->record($locked, 'fulfillment_status', $from, 'delivered', $actor);
            $this->audit->log('order.delivered', $locked, ['fulfillment_status' => $from], ['fulfillment_status' => 'delivered'], $actor);

            return $locked;
        });
    }

    public function completePickup(Order $order, ?User $actor = null): Order
    {
        // picked_up is set by dispatch(); this only completes the order.
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = $this->lockOrder($order);
            if ($locked->fulfillment_status !== 'picked_up' || $locked->status !== 'confirmed') {
                throw ValidationException::withMessages(['status' => 'إكمال الاستلام يتطلب طلبًا مؤكدًا تم استلامه.']);
            }
            $locked->status = 'completed';
            $locked->save();
            $this->record($locked, 'status', 'confirmed', 'completed', $actor, 'اكتمل الاستلام');
            $this->audit->log('order.completed', $locked, ['status' => 'confirmed'], ['status' => 'completed'], $actor);

            return $locked;
        });
    }

    // ---- Returns (simple, documented; never overrides consumer rights) ----

    public function requestReturn(Order $order, string $reason, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $reason, $actor): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('return_status', $locked->return_status, 'requested', Order::RETURN_TRANSITIONS);
            if (! in_array($locked->fulfillment_status, ['delivered', 'picked_up'], true)) {
                throw ValidationException::withMessages(['return' => 'طلب الاسترجاع متاح بعد استلام البضاعة؛ قبل ذلك استخدم الإلغاء.']);
            }
            $from = $locked->return_status;
            $locked->return_status = 'requested';
            $locked->return_requested_at = now();
            $locked->return_reason = $reason;
            $locked->save();
            $this->record($locked, 'return_status', $from, 'requested', $actor, $reason);
            $this->audit->log('order.return_requested', $locked, ['return_status' => $from], ['return_status' => 'requested'], $actor);

            return $locked;
        });
    }

    public function decideReturn(Order $order, bool $approve, ?User $actor = null, ?string $reason = null): Order
    {
        $target = $approve ? 'approved' : 'rejected';

        return $this->transition($order, 'return_status', $target, $actor, null, $reason);
    }

    /**
     * Receive returned goods, fully or partially, per order item.
     *
     * Lines: order_item_id => ['sound' => int, 'damaged' => int].
     * Sound units restock exactly once through InventoryService; damaged
     * units are documented (`return_damaged`) and never restock. The
     * cumulative returned quantity per item (across all receipts) can
     * never exceed the sold quantity. Receipts accumulate: the order
     * stays `partially_received` until every sold unit is back, then
     * `received` + fulfilment `returned`.
     *
     * Idempotent per order: replaying the same idempotency key with the
     * same content returns the original receipt with no new stock or
     * money movement; the same key with different content is rejected.
     *
     * An optional refund amount is booked in the collection ledger in
     * the same transaction and linked to the receipt; it can never
     * exceed the net amount held (ledger rule). The refund amount is
     * determined by the admin (no automatic proration of shipping/tax
     * is invented); see suggestedReturnRefundMinor() for a prefill.
     *
     * @param  array<int, array{sound?: int, damaged?: int}>  $lines
     */
    public function receivePartialReturn(
        Order $order,
        array $lines,
        string $idempotencyKey,
        ?User $actor = null,
        ?string $refundAmount = null,
        string $refundMethod = 'bank_transfer',
        ?string $refundReference = null,
        ?string $note = null,
    ): OrderReturn {
        $normalized = $this->normalizeReturnLines($lines);
        if ($normalized === []) {
            throw ValidationException::withMessages(['return' => 'حدّد كمية مسترجعة واحدة على الأقل.']);
        }
        if (trim($idempotencyKey) === '') {
            throw ValidationException::withMessages(['return' => 'مفتاح عدم التكرار مطلوب لاستلام المرتجع.']);
        }
        $keyHash = hash('sha256', trim($idempotencyKey));
        $fingerprint = hash('sha256', json_encode([
            'lines' => $normalized,
            'refund_amount' => $refundAmount,
            'refund_method' => $refundAmount !== null ? $refundMethod : null,
            'refund_reference' => $refundReference,
        ], JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use ($order, $normalized, $keyHash, $fingerprint, $actor, $refundAmount, $refundMethod, $refundReference, $note): OrderReturn {
            $locked = $this->lockOrder($order);

            $existing = OrderReturn::query()
                ->where('order_id', $locked->id)
                ->where('idempotency_key_hash', $keyHash)
                ->first();
            if ($existing !== null) {
                if (! hash_equals($existing->content_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages([
                        'return' => 'مفتاح عدم التكرار مستخدم سابقًا بمحتوى مختلف لهذا الطلب.',
                    ]);
                }

                return $existing; // replay: no stock/money movement again
            }

            if (! in_array($locked->return_status, ['approved', 'partially_received'], true)) {
                throw ValidationException::withMessages([
                    'return_status' => 'استلام المرتجع يتطلب استرجاعًا معتمدًا؛ الحالة الحالية «'.$locked->return_status.'».',
                ]);
            }
            if (! in_array($locked->fulfillment_status, ['delivered', 'picked_up'], true)) {
                throw ValidationException::withMessages(['return' => 'البضاعة لم تُسلَّم للعميل؛ لا استرجاع قبل الاستلام.']);
            }

            $items = $locked->items()->whereIn('id', array_keys($normalized))->get()->keyBy('id');
            foreach ($normalized as $itemId => $line) {
                $item = $items->get($itemId);
                if ($item === null) {
                    throw ValidationException::withMessages(['return' => 'بند الاسترجاع لا ينتمي لهذا الطلب.']);
                }
                $alreadyReturned = $item->returnedQuantity();
                if ($alreadyReturned + $line['sound'] + $line['damaged'] > $item->quantity) {
                    throw ValidationException::withMessages([
                        'return' => 'كمية استرجاع «'.$item->name.'» تتجاوز المباع مطروحًا منه المسترجع سابقًا (المتبقي القابل للاسترجاع: '
                            .max(0, $item->quantity - $alreadyReturned).').',
                    ]);
                }
            }

            // Lock product rows in ascending id order (consistent order).
            $products = $this->lockedProductsFor($locked);

            $receipt = OrderReturn::query()->create([
                'order_id' => $locked->id,
                'user_id' => $actor?->id,
                'idempotency_key_hash' => $keyHash,
                'content_fingerprint' => $fingerprint,
                'refund_amount' => $refundAmount !== null ? Money::toDecimal(Money::toMinor($refundAmount)) : null,
                'note' => $note !== null ? mb_substr($note, 0, 190) : null,
                'received_at' => now(),
            ]);

            $soundTotal = 0;
            $damagedTotal = 0;
            foreach ($normalized as $itemId => $line) {
                $item = $items->get($itemId);
                $receipt->items()->create([
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity_sound' => $line['sound'],
                    'quantity_damaged' => $line['damaged'],
                ]);
                $soundTotal += $line['sound'];
                $damagedTotal += $line['damaged'];
                $product = $item->product_id !== null ? ($products[$item->product_id] ?? null) : null;
                // Return lines count SALE units; stock moves in base
                // units via the snapshot factor (ADR-020).
                $factor = max(1, (int) ($item->conversion_factor ?? 1));
                if ($product !== null && $line['sound'] > 0) {
                    $this->inventory->returnForOrder($product, $line['sound'] * $factor, $locked, $actor?->id);
                }
                if ($product !== null && $line['damaged'] > 0) {
                    $this->inventory->recordDamagedReturn($product, $line['damaged'] * $factor, $locked, $actor?->id);
                }
            }

            $fullyReturned = $locked->items()->get()
                ->every(fn ($item): bool => $item->returnedQuantity() >= $item->quantity);
            $from = $locked->return_status;
            $target = $fullyReturned ? 'received' : 'partially_received';
            $this->assertTransition('return_status', $from, $target, Order::RETURN_TRANSITIONS);
            $locked->return_status = $target;
            if ($fullyReturned) {
                $locked->fulfillment_status = 'returned';
            }
            $locked->unsetRelation('paymentRecords');
            if ($refundAmount === null && $fullyReturned && $locked->netCollectedMinor() > 0
                && in_array($locked->payment_status, ['paid', 'partially_paid'], true)) {
                $this->setPaymentStatus($locked, 'refund_pending', $actor, 'استلام مرتجع مدفوع كليًا/جزئيًا');
            }
            $locked->save();

            if ($refundAmount !== null) {
                // Same transaction: a rejected refund rolls the receipt back.
                $record = app(PaymentLedgerService::class)->recordRefund(
                    $locked, $refundAmount, $refundMethod, $refundReference, $actor,
                    'استرداد مرتبط باستلام مرتجع #'.$receipt->id,
                );
                $receipt->forceFill(['refund_record_id' => $record->id])->save();
            }

            $historyNote = 'استلام مرتجع'.($fullyReturned ? ' كامل' : ' جزئي')
                .': سليم '.$soundTotal.' عاد للمخزون، تالف '.$damagedTotal.' موثق ولا يعود للقابل للبيع'
                .($refundAmount !== null ? '، واسترداد '.$refundAmount.' ر.س في سجل التحصيل' : '');
            $this->record($locked, 'return_status', $from, $target, $actor, $historyNote);
            $this->audit->log('order.return_received', $locked, ['return_status' => $from], [
                'return_status' => $target,
                'order_return_id' => $receipt->id,
                'lines' => $normalized,
                'refund_amount' => $refundAmount,
            ], $actor);

            return $receipt->fresh('items');
        });
    }

    /**
     * Prefill suggestion only: value of the returned units at snapshot
     * unit prices, capped at the net amount held. Shipping/tax proration
     * is a merchant policy decision and is never invented here.
     *
     * @param  array<int, array{sound?: int, damaged?: int}>  $lines
     */
    public function suggestedReturnRefundMinor(Order $order, array $lines): int
    {
        $normalized = $this->normalizeReturnLines($lines);
        $items = $order->items()->whereIn('id', array_keys($normalized))->get()->keyBy('id');
        $sum = 0;
        foreach ($normalized as $itemId => $line) {
            $item = $items->get($itemId);
            if ($item !== null) {
                $sum += Money::toMinor((string) $item->unit_price) * ($line['sound'] + $line['damaged']);
            }
        }

        return min($sum, max(0, $order->netCollectedMinor()));
    }

    /**
     * Legacy full receipt: everything still returnable, with damaged
     * quantities given per product. Delegates to the partial receipt so
     * stock/money rules live in exactly one place.
     *
     * @param  array<int, int>  $damagedQuantities  product_id => damaged BASE units
     */
    public function receiveReturn(Order $order, ?User $actor = null, array $damagedQuantities = []): Order
    {
        $fresh = $order->fresh('items');
        $lines = [];
        $damagedLeft = [];
        foreach ($damagedQuantities as $productId => $damaged) {
            if (! is_int($damaged) || $damaged < 0) {
                throw ValidationException::withMessages(['return' => 'كمية التالف غير صالحة.']);
            }
            $damagedLeft[(int) $productId] = $damaged;
        }
        foreach ($fresh->items as $item) {
            $returnable = $item->returnableQuantity();
            if ($returnable < 1) {
                continue;
            }
            $damaged = min($returnable, $damagedLeft[$item->product_id] ?? 0);
            if ($item->product_id !== null && isset($damagedLeft[$item->product_id])) {
                $damagedLeft[$item->product_id] -= $damaged;
            }
            $lines[$item->id] = ['sound' => $returnable - $damaged, 'damaged' => $damaged];
        }
        foreach ($damagedLeft as $left) {
            if ($left > 0) {
                throw ValidationException::withMessages([
                    'return' => 'كمية التالف لمنتج ما تتجاوز كمية الطلب أو المنتج غير موجود في الطلب.',
                ]);
            }
        }
        $this->receivePartialReturn($fresh, $lines, 'full-receipt-'.bin2hex(random_bytes(16)), $actor);

        return $order->fresh();
    }

    /** Close a fully received return once no money is held for it. */
    public function closeReturn(Order $order, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('return_status', $locked->return_status, 'closed', Order::RETURN_TRANSITIONS);
            $locked->unsetRelation('paymentRecords');
            if ($locked->netCollectedMinor() > 0) {
                throw ValidationException::withMessages([
                    'return' => 'لا يُغلق الاسترجاع وما زال مبلغ محصّل بيد المتجر؛ سجّل الاسترداد أولًا.',
                ]);
            }
            $locked->return_status = 'closed';
            $locked->save();
            $this->record($locked, 'return_status', 'received', 'closed', $actor, 'إغلاق الاسترجاع بعد تسوية المبلغ');
            $this->audit->log('order.return_closed', $locked, ['return_status' => 'received'], ['return_status' => 'closed'], $actor);

            return $locked;
        });
    }

    /**
     * @param  array<int, array{sound?: int, damaged?: int}>  $lines
     * @return array<int, array{sound: int, damaged: int}>
     */
    private function normalizeReturnLines(array $lines): array
    {
        $normalized = [];
        foreach ($lines as $itemId => $line) {
            $sound = $line['sound'] ?? 0;
            $damaged = $line['damaged'] ?? 0;
            if (! is_int($sound) || ! is_int($damaged) || $sound < 0 || $damaged < 0) {
                throw ValidationException::withMessages(['return' => 'كميات الاسترجاع يجب أن تكون أعدادًا صحيحة غير سالبة.']);
            }
            if ($sound + $damaged > 0) {
                $normalized[(int) $itemId] = ['sound' => $sound, 'damaged' => $damaged];
            }
        }
        ksort($normalized);

        return $normalized;
    }

    /**
     * Record a refund in the collection ledger (full net amount held, or
     * the given partial amount). Status/balance reconcile from the ledger.
     */
    public function markRefunded(Order $order, ?User $actor = null, bool $partial = false, ?string $amount = null, ?string $reference = null): Order
    {
        $net = $order->fresh()->netCollectedMinor();
        if ($net <= 0) {
            throw ValidationException::withMessages(['payment' => 'لا يوجد مبلغ محصّل قابل للاسترداد لهذا الطلب.']);
        }
        if ($partial && $amount === null) {
            throw ValidationException::withMessages(['amount' => 'حدّد مبلغ الاسترداد الجزئي.']);
        }
        app(PaymentLedgerService::class)->recordRefund(
            $order,
            $amount ?? Money::toDecimal($net),
            in_array($order->payment_method, PaymentLedgerService::MANUAL_METHODS, true)
                ? (string) $order->payment_method : 'bank_transfer',
            $reference,
            $actor,
            'استرداد يدوي موثق إداريًا',
        );

        return $order->fresh();
    }

    /**
     * Confirm full manual payment (COD/bank transfer): books the whole
     * remaining balance as a collection record with the actor.
     */
    public function markPaidManually(Order $order, ?User $actor = null, ?string $reference = null): Order
    {
        $fresh = $order->fresh();
        if (in_array($fresh->status, ['cancelled', 'expired'], true)) {
            throw ValidationException::withMessages(['payment' => 'لا يمكن تسجيل دفع لطلب ملغي/منتهٍ؛ عالجه كدفع متأخر للمراجعة.']);
        }
        $remaining = $fresh->remainingMinor();
        if ($remaining <= 0) {
            throw ValidationException::withMessages(['payment' => 'الطلب مدفوع بالكامل؛ لا يوجد رصيد متبقٍ للتحصيل.']);
        }
        app(PaymentLedgerService::class)->recordCollection(
            $order,
            Money::toDecimal($remaining),
            in_array($fresh->payment_method, PaymentLedgerService::MANUAL_METHODS, true)
                ? (string) $fresh->payment_method : 'cash',
            $reference,
            $actor,
            'تأكيد دفع يدوي (استلام/تحويل) — تحصيل الرصيد المتبقي كاملًا',
        );

        return $order->fresh();
    }

    // ---- Delivery failure / refused receipt / return to warehouse ----

    /** A delivery attempt failed; goods are still out. Retry or warehouse return follows. */
    public function markDeliveryFailed(Order $order, ?User $actor = null, ?string $reason = null): Order
    {
        return $this->deliveryOutcome($order, 'delivery_failed', $actor, $reason);
    }

    /** Customer refused receipt; goods must come back to the warehouse. */
    public function markRefused(Order $order, ?User $actor = null, ?string $reason = null): Order
    {
        return $this->deliveryOutcome($order, 'refused', $actor, $reason);
    }

    private function deliveryOutcome(Order $order, string $target, ?User $actor, ?string $reason): Order
    {
        return DB::transaction(function () use ($order, $target, $actor, $reason): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('fulfillment_status', $locked->fulfillment_status, $target, Order::FULFILLMENT_TRANSITIONS);
            $from = $locked->fulfillment_status;
            $locked->fulfillment_status = $target;
            $locked->delivery_failure_reason = $reason !== null ? mb_substr($reason, 0, 190) : null;
            $locked->save();
            $this->record($locked, 'fulfillment_status', $from, $target, $actor, $reason);
            $this->audit->log('order.'.$target, $locked, ['fulfillment_status' => $from],
                ['fulfillment_status' => $target, 'reason' => $reason], $actor);

            return $locked;
        });
    }

    /** Retry delivery after a failed attempt. Stock was issued once at dispatch; no new issue. */
    public function retryDelivery(Order $order, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('fulfillment_status', $locked->fulfillment_status, 'shipped', Order::FULFILLMENT_TRANSITIONS);
            $from = $locked->fulfillment_status;
            $locked->fulfillment_status = 'shipped';
            $locked->delivery_failure_reason = null;
            $locked->save();
            $this->record($locked, 'fulfillment_status', $from, 'shipped', $actor, 'إعادة محاولة التوصيل');
            $this->audit->log('order.delivery_retried', $locked, ['fulfillment_status' => $from],
                ['fulfillment_status' => 'shipped'], $actor);

            return $locked;
        });
    }

    /**
     * Goods are back in the warehouse after failed delivery / refused
     * receipt: sound units restock exactly once through InventoryService,
     * damaged units are documented and never restocked. The state guard
     * makes a second receipt impossible (no double restock). Collected
     * money moves to refund_pending; an unpaid COD order simply closes
     * with nothing due.
     *
     * @param  array<int, int>  $damagedQuantities  product_id => damaged BASE units
     */
    public function receiveBackToWarehouse(Order $order, ?User $actor = null, array $damagedQuantities = []): Order
    {
        return DB::transaction(function () use ($order, $actor, $damagedQuantities): Order {
            $locked = $this->lockOrder($order);
            $this->assertTransition('fulfillment_status', $locked->fulfillment_status, 'returned_to_warehouse', Order::FULFILLMENT_TRANSITIONS);
            if ($locked->issued_at === null) {
                throw ValidationException::withMessages(['stock' => 'بضاعة هذا الطلب لم تخرج أصلًا؛ لا عودة للمستودع.']);
            }
            $products = $this->lockedProductsFor($locked);
            foreach ($damagedQuantities as $productId => $damaged) {
                if (! isset($products[(int) $productId]) || ! is_int($damaged)
                    || $damaged < 0 || $damaged > $this->itemQuantity($locked, (int) $productId)) {
                    throw ValidationException::withMessages([
                        'return' => 'كمية التالف لمنتج ما تتجاوز كمية الطلب أو المنتج غير موجود في الطلب.',
                    ]);
                }
            }
            $damagedTotal = 0;
            foreach ($products as $productId => $product) {
                $quantity = $this->itemQuantity($locked, $productId);
                $damaged = (int) ($damagedQuantities[$productId] ?? 0);
                $damagedTotal += $damaged;
                if ($quantity - $damaged > 0) {
                    $this->inventory->returnForOrder($product, $quantity - $damaged, $locked, $actor?->id);
                }
                if ($damaged > 0) {
                    $this->inventory->recordDamagedReturn($product, $damaged, $locked, $actor?->id);
                }
            }
            $from = $locked->fulfillment_status;
            $locked->fulfillment_status = 'returned_to_warehouse';
            $locked->reservation_status = 'returned';
            if (in_array($locked->status, ['pending', 'confirmed'], true)) {
                $fromStatus = $locked->status;
                $locked->status = 'cancelled';
                $locked->cancelled_at = now();
                $locked->cancellation_reason = $from === 'refused'
                    ? 'رفض العميل الاستلام وعادت البضاعة للمستودع.'
                    : 'فشل التوصيل وعادت البضاعة للمستودع.';
                $this->record($locked, 'status', $fromStatus, 'cancelled', $actor, $locked->cancellation_reason);
            }
            $locked->unsetRelation('paymentRecords');
            if ($locked->netCollectedMinor() > 0
                && in_array($locked->payment_status, ['paid', 'partially_paid'], true)) {
                $this->setPaymentStatus($locked, 'refund_pending', $actor, 'عودة البضاعة للمستودع مع مبلغ محصّل');
            }
            $locked->save();
            $note = $damagedTotal > 0
                ? 'عودة للمستودع: السليم عاد للمخزون، والتالف ('.$damagedTotal.') موثق ولا يعود للقابل للبيع'
                : 'عودة البضاعة للمستودع وإعادتها للمخزون';
            $this->record($locked, 'fulfillment_status', $from, 'returned_to_warehouse', $actor, $note);
            $this->audit->log('order.returned_to_warehouse', $locked, ['fulfillment_status' => $from], [
                'fulfillment_status' => 'returned_to_warehouse',
                'damaged_quantities' => $damagedQuantities,
            ], $actor);

            return $locked;
        });
    }

    /**
     * Admin explicitly accepts a late payment: re-reserve atomically if
     * stock is available and revive the order as confirmed. If stock is
     * gone the order stays in review for refund — never silently revived.
     */
    public function acceptLatePayment(Order $order, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = $this->lockOrder($order);
            if ($locked->payment_status !== 'paid_late_review') {
                throw ValidationException::withMessages(['payment' => 'هذا الطلب ليس في حالة دفع متأخر للمراجعة.']);
            }
            $products = $this->lockedProductsFor($locked);
            foreach ($products as $productId => $product) {
                $quantity = $this->itemQuantity($locked, $productId);
                if ($quantity > 0 && $product->availableQuantity() < $quantity) {
                    throw ValidationException::withMessages([
                        'stock' => 'المخزون لم يعد متاحًا لإحياء الطلب؛ عالجه بالاسترداد.',
                    ]);
                }
            }
            foreach ($products as $productId => $product) {
                $quantity = $this->itemQuantity($locked, $productId);
                if ($quantity > 0) {
                    $this->inventory->reserveForOrder($product, $quantity, $locked, $actor?->id);
                }
            }
            $fromStatus = $locked->status;
            $locked->status = 'confirmed';
            $locked->confirmed_at = now();
            $locked->cancelled_at = null;
            $locked->cancellation_reason = null;
            $locked->reservation_status = 'active';
            $locked->reservation_expires_at = null;
            $locked->needs_review = false;
            $locked->review_reason = null;
            $locked->unsetRelation('paymentRecords');
            $this->setPaymentStatus(
                $locked,
                $locked->netCollectedMinor() >= Money::toMinor((string) $locked->total) ? 'paid' : 'partially_paid',
                $actor,
                'قبول إداري لدفع متأخر مع إعادة حجز',
            );
            $locked->save();
            $this->record($locked, 'status', $fromStatus, 'confirmed', $actor, 'قبول دفع متأخر وإعادة حجز');
            $this->audit->log('order.late_payment_accepted', $locked, ['status' => $fromStatus], ['status' => 'confirmed'], $actor);

            return $locked;
        });
    }

    /**
     * Goods may leave (stock issued) only for a confirmed order whose
     * payment method's condition is met: prepaid methods (bank transfer,
     * provider/fake, unknown) require full payment; methods configured in
     * store.dispatch.require_paid_except_methods (default: cash on
     * delivery, collected at receipt by definition) may dispatch unpaid.
     * Partial payment never satisfies a prepaid method.
     */
    private function assertDispatchAllowed(Order $locked): void
    {
        if ((bool) config('store.dispatch.require_confirmed_order', true)
            && $locked->status !== 'confirmed') {
            throw ValidationException::withMessages([
                'status' => 'لا يمكن صرف مخزون طلب غير مؤكد؛ أكّد الطلب أولًا.',
            ]);
        }
        $exceptMethods = (array) config('store.dispatch.require_paid_except_methods', ['cash_on_delivery']);
        if (! in_array($locked->payment_method, $exceptMethods, true)
            && $locked->payment_status !== 'paid') {
            throw ValidationException::withMessages([
                'payment' => 'لا يمكن صرف مخزون طلب لم يُدفع كاملًا لطريقة دفع مسبقة؛ أكّد استلام الدفع أولًا.',
            ]);
        }
    }

    // ---- Internals ----

    private function transition(Order $order, string $field, string $target, ?User $actor, ?callable $mutate = null, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $field, $target, $actor, $mutate, $reason): Order {
            $locked = $this->lockOrder($order);
            $map = match ($field) {
                'status' => Order::STATUS_TRANSITIONS,
                'fulfillment_status' => Order::FULFILLMENT_TRANSITIONS,
                'return_status' => Order::RETURN_TRANSITIONS,
                default => [],
            };
            $this->assertTransition($field, $locked->{$field}, $target, $map);
            $from = $locked->{$field};
            if ($mutate !== null) {
                $mutate($locked);
            }
            $locked->{$field} = $target;
            $locked->save();
            $this->record($locked, $field, $from, $target, $actor, $reason);
            $this->audit->log('order.'.$field.'_changed', $locked, [$field => $from], [$field => $target], $actor);

            return $locked;
        });
    }

    public function setPaymentStatus(Order $locked, string $target, ?User $actor, ?string $reason = null): void
    {
        $this->assertTransition('payment_status', $locked->payment_status, $target, Order::PAYMENT_TRANSITIONS);
        $from = $locked->payment_status;
        $locked->payment_status = $target;
        $this->record($locked, 'payment_status', $from, $target, $actor, $reason);
    }

    private function releaseReservation(Order $locked, ?User $actor, string $note, bool $expired = false): void
    {
        if ($locked->reservation_status !== 'active') {
            return; // already released/issued: double release is impossible
        }
        foreach ($this->lockedProductsFor($locked) as $productId => $product) {
            $quantity = $this->itemQuantity($locked, $productId);
            if ($quantity > 0) {
                $this->inventory->releaseForOrder($product, $quantity, $locked, $actor?->id, $note);
            }
        }
        $locked->reservation_status = $expired ? 'expired' : 'released';
        $locked->reservation_expires_at = null;
    }

    private function lockOrder(Order $order): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($order->id);
    }

    /**
     * Product rows locked in ascending id order (consistent everywhere).
     *
     * @return array<int, Product>
     */
    public function lockedProductsFor(Order $order): array
    {
        $ids = $order->items()->whereNotNull('product_id')->pluck('product_id')->unique()->sort()->values();

        return Product::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();
    }

    /**
     * Stock amount for a product in BASE units (ADR-020): sale-unit
     * quantities × their snapshot conversion factors, aggregated across
     * lines. Every reserve/release/issue/return uses this, never the
     * sale-unit count.
     */
    private function itemQuantity(Order $order, int $productId): int
    {
        return (int) $order->items()->where('product_id', $productId)
            ->sum(DB::raw('COALESCE(base_quantity, quantity * conversion_factor)'));
    }

    /**
     * @param  array<string, list<string>>  $map
     */
    private function assertTransition(string $field, string $from, string $to, array $map): void
    {
        if (! in_array($to, $map[$from] ?? [], true)) {
            throw ValidationException::withMessages([
                $field => 'انتقال غير مسموح من «'.$from.'» إلى «'.$to.'».',
            ]);
        }
    }

    private function record(Order $order, string $field, ?string $from, string $to, ?User $actor, ?string $reason = null): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'user_id' => $actor?->id,
            'field' => $field,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason !== null ? mb_substr($reason, 0, 190) : null,
        ]);
    }
}
