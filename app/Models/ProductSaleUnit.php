<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One way to buy a product (ADR-020): e.g. retail «ربطة» or wholesale
 * «كرتون». Stock is shared on the product in base units; buying one sale
 * unit consumes conversion_factor base units. A unit without an approved
 * price or an approved conversion factor — or still pending institution
 * approval — is never sellable, server-side and in the UI.
 */
class ProductSaleUnit extends Model
{
    protected $fillable = [
        'product_id', 'name', 'kind', 'price', 'conversion_factor',
        'contains_label', 'min_order_quantity', 'order_multiple',
        'is_available', 'is_default', 'pending_approval', 'sort_order',
    ];

    protected $appends = ['is_sellable', 'available_quantity', 'not_sellable_reason'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'conversion_factor' => 'integer',
            'min_order_quantity' => 'integer',
            'order_multiple' => 'integer',
            'is_available' => 'boolean',
            'is_default' => 'boolean',
            'pending_approval' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('is_available', true)
            ->where('pending_approval', false)
            ->whereNotNull('price')->where('price', '>', 0)
            ->whereNotNull('conversion_factor')->where('conversion_factor', '>=', 1);
    }

    /** Approved price + approved factor + available + not pending. */
    public function isSellable(): bool
    {
        return $this->is_available
            && ! $this->pending_approval
            && $this->price !== null
            && Money::toMinor((string) $this->price) > 0
            && $this->conversion_factor !== null
            && $this->conversion_factor >= 1;
    }

    /** Why this unit cannot be bought yet (admin/customer wording). */
    public function notSellableReason(): ?string
    {
        if ($this->isSellable()) {
            return null;
        }
        if (! $this->is_available) {
            return 'هذه الوحدة غير متاحة للبيع حاليًا.';
        }
        if ($this->pending_approval) {
            return 'هذه الوحدة بانتظار اعتماد المؤسسة.';
        }
        if ($this->conversion_factor === null) {
            return 'معامل تحويل هذه الوحدة غير معتمد؛ لا يمكن بيعها.';
        }

        return 'سعر هذه الوحدة غير معتمد؛ لا يمكن بيعها.';
    }

    /** Whole sale units the shared base stock can still cover. */
    public function availableQuantity(): int
    {
        if (! $this->isSellable() || $this->product === null) {
            return 0;
        }

        return intdiv($this->product->availableQuantity(), $this->conversion_factor);
    }

    /** Arabic reason a quantity violates this unit's min/multiple rules. */
    public function quantityIssue(int $quantity, string $productName): ?string
    {
        if ($this->min_order_quantity !== null && $quantity < $this->min_order_quantity) {
            return 'الحد الأدنى لطلب «'.$productName.'» هو '.$this->min_order_quantity.' '.$this->name.'.';
        }
        if ($this->order_multiple !== null && $quantity % $this->order_multiple !== 0) {
            return 'يُطلب «'.$productName.'» بمضاعفات '.$this->order_multiple.' '.$this->name.'.';
        }

        return null;
    }

    public function getIsSellableAttribute(): bool
    {
        return $this->isSellable();
    }

    public function getNotSellableReasonAttribute(): ?string
    {
        return $this->notSellableReason();
    }

    public function getAvailableQuantityAttribute(): int
    {
        return $this->availableQuantity();
    }
}
