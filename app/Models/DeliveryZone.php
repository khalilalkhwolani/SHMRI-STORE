<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Merchant-managed delivery zone. `fee = null` means no approved fee:
 * the zone is never offered at checkout (missing fee ≠ free delivery).
 */
class DeliveryZone extends Model
{
    use HasFactory;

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

    /** Zones a customer may actually choose: active with an approved fee. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNotNull('fee')
            ->orderBy('sort_order')->orderBy('id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
