<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Services\AuditLogger;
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

        // Audit sensitive catalog changes with before/after values and the
        // acting user (AuditLogger resolves the actor; CLI runs record a
        // null actor). Stock changes are audited by InventoryService and
        // deletions by AppServiceProvider — not duplicated here.
        static::updated(function (Product $product): void {
            $changes = $product->getChanges();
            $audit = app(AuditLogger::class);

            $priceFields = array_intersect(['price', 'price_type', 'currency'], array_keys($changes));
            if ($priceFields !== []) {
                $old = $new = [];
                foreach (['price', 'price_type', 'currency'] as $field) {
                    $old[$field] = $product->getOriginal($field);
                    $new[$field] = $product->getAttribute($field);
                }
                $audit->log('product.price_changed', $product, $old, $new);
            }

            if (array_key_exists('status', $changes)) {
                $from = (string) $product->getOriginal('status');
                $to = (string) $product->status;
                $action = match (true) {
                    $to === ProductStatus::Published->value => 'product.published',
                    $from === ProductStatus::Published->value => 'product.unpublished',
                    default => 'product.status_changed',
                };
                $audit->log($action, $product, ['status' => $from], ['status' => $to]);
            }

            if (array_key_exists('sku', $changes)) {
                $audit->log('product.sku_changed', $product,
                    ['sku' => $product->getOriginal('sku')], ['sku' => $product->sku]);
            }

            if (array_key_exists('image_path', $changes)) {
                $audit->log('product.image_changed', $product,
                    ['image_path' => $product->getOriginal('image_path')],
                    ['image_path' => $product->image_path]);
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

    public function scopeVisibleForStorefront(Builder $query, bool $ownerPreview = false): Builder
    {
        if (! $ownerPreview) {
            return $this->scopePublished($query);
        }

        return $query->whereIn('status', [
            ProductStatus::Published->value,
            ProductStatus::Draft->value,
        ]);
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
