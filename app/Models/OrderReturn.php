<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One return-receipt event (partial or full). Append-only: corrections
 * are new events. Idempotent per order via idempotency_key_hash; the
 * refund booked with the receipt links to its ledger row.
 */
class OrderReturn extends Model
{
    protected $fillable = [
        'order_id', 'user_id', 'refund_record_id', 'idempotency_key_hash',
        'content_fingerprint', 'refund_amount', 'note', 'received_at',
    ];

    protected $hidden = ['idempotency_key_hash', 'content_fingerprint'];

    protected function casts(): array
    {
        return [
            'refund_amount' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnItem::class);
    }

    public function refundRecord(): BelongsTo
    {
        return $this->belongsTo(OrderPaymentRecord::class, 'refund_record_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
