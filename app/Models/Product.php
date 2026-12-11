<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'sku', 'short_description', 'description',
        'specifications', 'unit_label', 'price', 'currency', 'price_type',
        'stock_quantity', 'reserved_quantity', 'low_stock_threshold', 'image_path', 'status',
        'is_featured', 'published_at', 'meta_title', 'meta_description',
    ];

    protected $appends = ['image_url', 'available_quantity'];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if ($product->status === ProductStatus::Published->value && ! $product->published_at) {
                $product->published_at = now();
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->ordered();
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::Published->value)
            ->whereNotNull('published_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('category_id')
                    ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('is_active', true));
            });
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /** Available to promise: on-hand minus actively reserved. */
    public function availableQuantity(): int
    {
        return max(0, $this->stock_quantity - $this->reserved_quantity);
    }

    /** Only published products with an approved fixed price can be sold. */
    public function isPurchasable(): bool
    {
        return $this->status === ProductStatus::Published->value
            && $this->published_at !== null
            && $this->price_type === 'fixed'
            && $this->price !== null;
    }

    public function getAvailableQuantityAttribute(): int
    {
        return $this->availableQuantity();
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
