<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-item sound/damaged quantities of one return receipt. */
class OrderReturnItem extends Model
{
    protected $fillable = [
        'order_return_id', 'order_item_id', 'product_id',
        'quantity_sound', 'quantity_damaged',
    ];

    protected function casts(): array
    {
        return [
            'quantity_sound' => 'integer',
            'quantity_damaged' => 'integer',
        ];
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
