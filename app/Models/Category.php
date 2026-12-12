<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'description', 'sort_order', 'is_active', 'is_presentation'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'is_presentation' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_presentation', false);
    }

    public function scopeMerchant($query)
    {
        return $query->where('is_presentation', false);
    }

    public function scopeVisibleForStorefront($query, bool $ownerPreview = false)
    {
        // Presentation/demo categories never appear on the storefront;
        // presentation product copies live in merchant categories.
        $query->where('is_presentation', false);

        return $ownerPreview ? $query : $query->where('is_active', true);
    }
}
