<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Banner extends Model
{
    protected $appends = ['image_url'];

    public const PLACEMENTS = ['hero', 'strip'];

    protected $fillable = ['title', 'subtitle', 'image_path', 'link_url', 'button_label', 'placement', 'is_active', 'sort_order', 'is_presentation'];

    protected $attributes = ['placement' => 'strip', 'is_presentation' => false];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'is_presentation' => 'boolean'];
    }

    /**
     * Merchant banners only: presentation banners never reach the public
     * storefront in any mode (phase-1 isolation), and only active ones in
     * the requested placement are shown, in admin-defined order.
     */
    public function scopeVisibleForStorefront($query, ?string $placement = null)
    {
        $query->where('is_active', true)->where('is_presentation', false);
        if ($placement !== null) {
            $query->where('placement', $placement);
        }

        return $query;
    }

    public function scopeMerchant($query)
    {
        return $query->where('is_presentation', false);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
