<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'sku', 'name', 'unit_label',
        'unit_price', 'quantity', 'line_total',
        'sale_unit_id', 'sale_unit_name', 'conversion_factor', 'base_quantity',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'quantity' => 'integer',
            'conversion_factor' => 'integer',
            'base_quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function saleUnit(): BelongsTo
    {
        return $this->belongsTo(ProductSaleUnit::class, 'sale_unit_id');
    }

    /** Stock amount in base units (quantity × snapshot factor). */
    public function baseQuantity(): int
    {
        return $this->base_quantity ?? $this->quantity * max(1, (int) ($this->conversion_factor ?? 1));
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(OrderReturnItem::class);
    }

    /** Cumulative returned units (sound + damaged) across all receipts. */
    public function returnedQuantity(): int
    {
        return (int) $this->returnItems()
            ->selectRaw('COALESCE(SUM(quantity_sound + quantity_damaged), 0) AS total')
            ->value('total');
    }

    /** Units still with the customer (sold − returned). */
    public function returnableQuantity(): int
    {
        return max(0, $this->quantity - $this->returnedQuantity());
    }
}
