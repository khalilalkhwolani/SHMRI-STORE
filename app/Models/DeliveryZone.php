<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Merchant-managed delivery zone.
 *
 * Owner decision 2026-12-12 (ADR-018): the announced delivery areas are
 * الحمدانية، الرحيلي، أبحر، الريان; every other area is shown as
 * «قريباً ستكون متاحة» and cannot complete a delivery order server-side.
 * Pickup from the store is always the alternative.
 *
 * `fee = null` means no approved fee yet: the zone is still announced
 * (active zones are listed at checkout and on the delivery-areas page)
 * but a delivery order to it cannot be completed until the merchant
 * approves a fee in the panel — missing fee is never free delivery.
 */
class DeliveryZone extends Model
{
    use HasFactory;

    /** Owner-approved announced delivery areas (ADR-018, 2026-12-12). */
    public const APPROVED_AREA_NAMES = ['الحمدانية', 'الرحيلي', 'أبحر', 'الريان'];

    /**
     * Checkout sentinel for «منطقة أخرى — قريباً ستكون متاحة». It is not
     * a zone name and is always rejected server-side for delivery.
     */
    public const OTHER_AREA_VALUE = '__other_area__';

    protected $fillable = [
        'name', 'fee', 'delivery_time_text', 'free_delivery_included',
        'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'fee' => 'decimal:2',
            'free_delivery_included' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Announced zones: active, shown to customers (fee may be pending). */
    public function scopeAnnounced(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id');
    }

    /** Zones a delivery order may actually complete to: active + approved fee. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNotNull('fee')
            ->orderBy('sort_order')->orderBy('id');
    }

    /** Whether a delivery order can complete to this zone right now. */
    public function isCheckoutable(): bool
    {
        return $this->is_active && $this->fee !== null;
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
