<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorePage extends Model
{
    protected $fillable = ['title', 'slug', 'body', 'is_published', 'meta_title', 'meta_description', 'sort_order', 'is_presentation'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'is_presentation' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeVisibleForStorefront($query)
    {
        return $query->where('is_published', true)->where('is_presentation', false);
    }

    public function scopeMerchant($query)
    {
        return $query->where('is_presentation', false);
    }
}
