<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Guest order (V1: no customer accounts, deliberately no customer_id).
 * Guest identity is stored structured so a future account can be linked
 * by verified guest data; see docs/DECISIONS.md ADR-012.
 */
class Order extends Model
{
    use HasFactory;

    /** @var array<string, list<string>> */
    public const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled', 'expired'],
        'confirmed' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'expired' => [],
    ];

    /** @var array<string, list<string>> */
    public const PAYMENT_TRANSITIONS = [
        'unpaid' => ['pending', 'paid', 'partially_paid', 'failed', 'paid_late_review'],
        'pending' => ['paid', 'partially_paid', 'failed', 'unpaid', 'paid_late_review'],
        'failed' => ['pending', 'paid', 'partially_paid', 'paid_late_review'],
        // Part of the total received; remainder still due. Never treated
        // as paid for dispatch of prepaid methods.
        'partially_paid' => ['paid', 'refund_pending', 'partially_refunded', 'refunded'],
        'paid' => ['refund_pending', 'refunded', 'partially_refunded', 'partially_paid'],
        'refund_pending' => ['refunded', 'partially_refunded', 'paid', 'partially_paid'],
        'partially_refunded' => ['refund_pending', 'refunded', 'paid', 'partially_paid'],
        'refunded' => ['partially_paid', 'paid'],
        // Late payment after reservation expiry: never silently revived.
        // Admin either refunds it or explicitly accepts + re-reserves.
        'paid_late_review' => ['refund_pending', 'refunded', 'partially_refunded', 'paid', 'partially_paid'],
    ];

    /** @var array<string, list<string>> */
    public const FULFILLMENT_TRANSITIONS = [
        'unfulfilled' => ['preparing'],
        'preparing' => ['shipped', 'picked_up'],
        // Delivery failure / refused receipt never lose the goods:
        // a failed attempt may be retried (shipped again, stock already
        // issued exactly once) or the goods come back to the warehouse
        // and are restocked exactly once via InventoryService.
        'shipped' => ['delivered', 'delivery_failed', 'refused'],
        'delivery_failed' => ['shipped', 'returned_to_warehouse'],
        'refused' => ['returned_to_warehouse'],
        'returned_to_warehouse' => [],
        'delivered' => ['returned'],
        'picked_up' => ['returned'],
        'returned' => [],
    ];

    /** @var array<string, list<string>> */
    public const RETURN_TRANSITIONS = [
        'none' => ['requested'],
        'requested' => ['approved', 'rejected'],
        'approved' => ['partially_received', 'received', 'rejected'],
        // Partial receipts accumulate per item; further receipts stay
        // possible until every sold unit is back ('received').
        'partially_received' => ['partially_received', 'received', 'rejected'],
        'rejected' => ['requested'],
        'received' => ['closed'],
        'closed' => [],
    ];

    public const STATUS_LABELS = [
        'pending' => 'بانتظار التأكيد',
        'confirmed' => 'مؤكد',
        'completed' => 'مكتمل',
        'cancelled' => 'ملغي',
        'expired' => 'منتهي (انتهى الحجز)',
    ];

    public const PAYMENT_LABELS = [
        'unpaid' => 'غير مدفوع',
        'pending' => 'بانتظار الدفع',
        'paid' => 'مدفوع',
        'partially_paid' => 'مدفوع جزئيًا — باقٍ مستحق',
        'failed' => 'فشل الدفع',
        'refund_pending' => 'بانتظار الاسترداد',
        'refunded' => 'مسترد',
        'partially_refunded' => 'مسترد جزئيًا',
        'paid_late_review' => 'دفع متأخر — يحتاج مراجعة إدارية',
    ];

    public const PAYMENT_METHOD_LABELS = [
        'cash_on_delivery' => 'الدفع عند الاستلام',
        'bank_transfer' => 'تحويل بنكي',
        'fake' => 'الدفع الإلكتروني',
    ];

    public function paymentMethodLabel(): string
    {
        return self::PAYMENT_METHOD_LABELS[$this->payment_method] ?? (string) $this->payment_method;
    }

    public function paymentLabel(): string
    {
        if ($this->payment_status === 'unpaid' && $this->payment_method === 'cash_on_delivery') {
            return 'الدفع عند الاستلام';
        }
        if ($this->payment_status === 'unpaid' && $this->payment_method === 'bank_transfer') {
            return 'بانتظار التحويل';
        }

        return self::PAYMENT_LABELS[$this->payment_status] ?? $this->payment_status;
    }

    public const FULFILLMENT_LABELS = [
        'unfulfilled' => 'لم يُجهَّز بعد',
        'preparing' => 'قيد التجهيز',
        'shipped' => 'تم الشحن/خروج البضاعة',
        'delivered' => 'تم التوصيل',
        'picked_up' => 'تم الاستلام',
        'returned' => 'مُرجَع',
        'delivery_failed' => 'فشل التوصيل',
        'refused' => 'رفض العميل الاستلام',
        'returned_to_warehouse' => 'عادت البضاعة للمستودع',
    ];

    protected $fillable = [
        'public_reference', 'guest_name', 'guest_phone', 'guest_email',
        'guest_city', 'guest_address', 'guest_notes', 'fulfillment_method',
        'shipping_zone', 'delivery_zone_id', 'status', 'payment_status', 'fulfillment_status',
        'return_status', 'reservation_status', 'payment_method', 'currency',
        'subtotal', 'shipping_fee', 'free_delivery_applied', 'delivery_time_snapshot',
        'delivery_failure_reason', 'tax_amount', 'tax_rate_percent',
        'prices_include_tax', 'total', 'reservation_expires_at',
        'confirmed_at', 'cancelled_at', 'cancellation_reason', 'issued_at',
        'return_requested_at', 'return_reason', 'needs_review',
        'review_reason', 'guest_token_hash', 'guest_token_expires_at',
        'guest_token_revoked_at', 'idempotency_scope_hash',
        'idempotency_key_hash', 'content_fingerprint', 'policy_accepted_at',
        'policy_text_snapshot', 'admin_notes', 'is_presentation',
    ];

    protected $hidden = ['guest_token_hash', 'idempotency_scope_hash', 'idempotency_key_hash', 'content_fingerprint'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'tax_rate_percent' => 'decimal:2',
            'total' => 'decimal:2',
            'prices_include_tax' => 'boolean',
            'free_delivery_applied' => 'boolean',
            'needs_review' => 'boolean',
            'is_presentation' => 'boolean',
            'reservation_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'issued_at' => 'datetime',
            'return_requested_at' => 'datetime',
            'guest_token_expires_at' => 'datetime',
            'guest_token_revoked_at' => 'datetime',
            'policy_accepted_at' => 'datetime',
        ];
    }

    public function scopeMerchant($query)
    {
        return $query->where('is_presentation', false);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class)->latest();
    }

    public function paymentRecords(): HasMany
    {
        return $this->hasMany(OrderPaymentRecord::class)->latest('id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    /** Gross amount collected (ledger), minor units. */
    public function collectedMinor(): int
    {
        return $this->ledgerMinor('collection');
    }

    /** Gross amount refunded (ledger), minor units. */
    public function refundedMinor(): int
    {
        return $this->ledgerMinor('refund');
    }

    /** Net held for this order: collected − refunded, minor units. */
    public function netCollectedMinor(): int
    {
        return $this->collectedMinor() - $this->refundedMinor();
    }

    /**
     * Amount still due from the customer, minor units. A cancelled/expired
     * order with nothing collected owes nothing; money held above the
     * total is overpayment/refund-due, never a negative balance.
     */
    public function remainingMinor(): int
    {
        if (in_array($this->status, ['cancelled', 'expired'], true) && $this->netCollectedMinor() <= 0) {
            return 0;
        }

        return max(0, Money::toMinor((string) $this->total) - $this->netCollectedMinor());
    }

    /** Amount held above the order total (to refund), minor units. */
    public function overpaidMinor(): int
    {
        return max(0, $this->netCollectedMinor() - Money::toMinor((string) $this->total));
    }

    private function ledgerMinor(string $type): int
    {
        $records = $this->relationLoaded('paymentRecords')
            ? $this->paymentRecords->where('type', $type)
            : $this->paymentRecords()->where('type', $type)->get();

        return $records->sum(fn (OrderPaymentRecord $r): int => Money::toMinor((string) $r->amount));
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->latest('id');
    }

    public const RETURN_LABELS = [
        'none' => 'لا يوجد استرجاع',
        'requested' => 'استرجاع مطلوب — بانتظار القرار',
        'approved' => 'استرجاع معتمد — بانتظار الاستلام',
        'partially_received' => 'استُلم جزء من المرتجع',
        'received' => 'استُلم المرتجع كاملًا',
        'rejected' => 'استرجاع مرفوض',
        'closed' => 'استرجاع مغلق',
    ];

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isCancellableByGuest(): bool
    {
        return $this->status === 'pending' && $this->fulfillment_status === 'unfulfilled';
    }
}
