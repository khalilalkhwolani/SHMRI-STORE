<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One money movement against an order: a collection (COD cash, bank
 * transfer confirmed by admin, provider callback) or a refund. Rows are
 * append-only; corrections are new rows, never edits. The remaining
 * balance is always computed from this ledger server-side.
 */
class OrderPaymentRecord extends Model
{
    public const TYPE_LABELS = [
        'collection' => 'تحصيل',
        'refund' => 'استرداد',
    ];

    public const METHOD_LABELS = [
        'cash_on_delivery' => 'الدفع عند الاستلام',
        'bank_transfer' => 'تحويل بنكي',
        'cash' => 'نقدًا',
        'fake' => 'الدفع الإلكتروني',
    ];

    protected $fillable = [
        'order_id', 'payment_attempt_id', 'user_id', 'type', 'method',
        'amount', 'reference', 'note', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'recorded_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[$this->method] ?? $this->method;
    }
}
