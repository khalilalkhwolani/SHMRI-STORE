<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Banner extends Model
{
    protected $appends = ['image_url'];

    protected $fillable = ['title', 'subtitle', 'image_path', 'link_url', 'is_active', 'sort_order', 'is_presentation'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'is_presentation' => 'boolean'];
    }

    public function scopeVisibleForStorefront($query)
    {
        return $query->where('is_active', true)->where('is_presentation', false);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
