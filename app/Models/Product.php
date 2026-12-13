<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Services\AuditLogger;
use App\Services\StoreSettings;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'sku', 'short_description', 'description',
        'specifications', 'unit_label', 'price', 'currency', 'price_type',
        'stock_quantity', 'reserved_quantity', 'low_stock_threshold', 'image_path', 'status',
        'is_featured', 'published_at', 'meta_title', 'meta_description',
        'is_presentation', 'presentation_source_id', 'presentation_price',
        'size_label', 'color_label', 'pack_quantity', 'price_unit_label',
        'min_order_quantity', 'order_multiple', 'stock_tracked',
    ];

    protected $attributes = [
        'is_presentation' => false,
        'stock_tracked' => true,
    ];

    protected $appends = ['image_url', 'available_quantity', 'is_purchasable', 'minimum_valid_quantity'];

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
            'is_presentation' => 'boolean',
            'presentation_price' => 'decimal:2',
            'pack_quantity' => 'integer',
            'min_order_quantity' => 'integer',
            'order_multiple' => 'integer',
            'stock_tracked' => 'boolean',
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

    /** Sale units (ADR-020); empty = legacy single-unit behaviour. */
    public function saleUnits(): HasMany
    {
        return $this->hasMany(ProductSaleUnit::class)->ordered();
    }

    /** @return Collection<int, ProductSaleUnit> */
    public function sellableSaleUnits(): Collection
    {
        $units = $this->relationLoaded('saleUnits') ? $this->saleUnits : $this->saleUnits()->get();

        return $units->filter(fn (ProductSaleUnit $unit): bool => $unit->isSellable())->values();
    }

    public function hasSaleUnits(): bool
    {
        return $this->relationLoaded('saleUnits')
            ? $this->saleUnits->isNotEmpty()
            : $this->saleUnits()->exists();
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** The merchant product this presentation copy mirrors, if any. */
    public function presentationSource(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'presentation_source_id');
    }

    public function presentationCopy(): HasOne
    {
        return $this->hasOne(Product::class, 'presentation_source_id');
    }

    public function scopeMerchant(Builder $query): Builder
    {
        return $query->where('is_presentation', false);
    }

    public function scopePresentation(Builder $query): Builder
    {
        return $query->where('is_presentation', true);
    }

    /**
     * Presentation mode is active only outside production with the flag
     * on (StoreSettings hard-blocks production). In that mode the
     * storefront shows presentation copies instead of merchant rows, so
     * generated prices/stock can never be mistaken for merchant data;
     * outside it, presentation records are invisible everywhere public.
     */
    public static function presentationModeActive(): bool
    {
        return app(StoreSettings::class)->demoCommerceEnabled();
    }

    private function applyPresentationVisibility(Builder $query): Builder
    {
        if (self::presentationModeActive()) {
            // Only copies of real merchant products are shown; seeded
            // demo records (no source) never reach the storefront.
            return $query->where('is_presentation', true)
                ->whereNotNull('presentation_source_id');
        }

        return $query->where('is_presentation', false);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $this->applyActiveCategoryConstraint(
            $this->applyPresentationVisibility($query)
                ->where('status', ProductStatus::Published->value)
                ->whereNotNull('published_at')
        );
    }

    /** Merchant products only, regardless of presentation mode (sitemap, export, stats). */
    public function scopeMerchantPublished(Builder $query): Builder
    {
        return $this->applyActiveCategoryConstraint(
            $query->merchant()
                ->where('status', ProductStatus::Published->value)
                ->whereNotNull('published_at')
        );
    }

    /**
     * A product is public only in an active merchant category whose
     * main category (when nested, ADR-019) is also active — deactivating
     * البلاستيك hides its subcategories' products everywhere, not just
     * on the category page.
     */
    private function applyActiveCategoryConstraint(Builder $query): Builder
    {
        return $query->where(function (Builder $builder): void {
            $builder->whereNull('category_id')
                ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery
                    ->where('is_active', true)
                    ->where('is_presentation', false)
                    ->where(fn (Builder $nested) => $nested
                        ->whereNull('parent_id')
                        ->orWhereHas('parent', fn (Builder $parent) => $parent
                            ->where('is_active', true)
                            ->where('is_presentation', false))));
        });
    }

    public function scopeVisibleForStorefront(Builder $query, bool $ownerPreview = false): Builder
    {
        if (! $ownerPreview) {
            return $this->scopePublished($query);
        }

        // Owner preview inspects merchant drafts/published rows; it never
        // mixes presentation copies into the merchant catalog.
        return $query->merchant()->whereIn('status', [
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

    /** Placeholder units from photo import are not approved sale units. */
    public const PLACEHOLDER_UNITS = ['حسب الاستفسار', 'بحسب الطلب', 'وحدة للمراجعة', 'وحدة البيع للمراجعة', ''];

    public function hasApprovedSaleUnit(): bool
    {
        return ! in_array(trim((string) $this->unit_label), self::PLACEHOLDER_UNITS, true);
    }

    /**
     * A product can be bought only with complete approved sale data:
     * published, approved fixed price > 0, approved sale unit and a known
     * (tracked) stock balance. Presentation copies are purchasable only
     * while presentation mode is active (never in production), and
     * merchant rows are not purchasable during presentation, so a
     * presentation order can never touch merchant stock or prices.
     */
    public function isPurchasable(): bool
    {
        if ($this->status !== ProductStatus::Published->value || $this->published_at === null) {
            return false;
        }

        if ($this->category_id !== null) {
            $categoryActive = $this->relationLoaded('category')
                ? ($this->category !== null && $this->category->is_active && ! $this->category->is_presentation)
                : Category::query()->whereKey($this->category_id)
                    ->where('is_active', true)->where('is_presentation', false)->exists();
            if (! $categoryActive) {
                return false;
            }
        }

        if ($this->is_presentation) {
            return $this->presentation_source_id !== null && self::presentationModeActive()
                && $this->hasLegacyApprovedPrice();
        }

        if (self::presentationModeActive()) {
            return false;
        }

        if ($this->stock_tracked === false) {
            return false;
        }

        // ADR-020: with sale units, at least one approved sellable unit
        // makes the product purchasable (its price/factor are the
        // approved sale data). Without sale units, the legacy approved
        // price + unit_label rules apply unchanged.
        if ($this->hasSaleUnits()) {
            return $this->sellableSaleUnits()->isNotEmpty();
        }

        return $this->hasLegacyApprovedPrice() && $this->hasApprovedSaleUnit();
    }

    private function hasLegacyApprovedPrice(): bool
    {
        return $this->price_type === 'fixed'
            && $this->price !== null
            && Money::toMinor((string) $this->price) > 0;
    }

    /** Arabic reason a quantity violates min/multiple rules, or null. */
    public function quantityIssue(int $quantity): ?string
    {
        if ($this->min_order_quantity !== null && $quantity < $this->min_order_quantity) {
            return 'الحد الأدنى لطلب «'.$this->name.'» هو '.$this->min_order_quantity.' '.$this->unit_label.'.';
        }
        if ($this->order_multiple !== null && $quantity % $this->order_multiple !== 0) {
            return 'يُطلب «'.$this->name.'» بمضاعفات '.$this->order_multiple.' '.$this->unit_label.'.';
        }

        return null;
    }

    /** Smallest valid order quantity (for quantity inputs). */
    public function minimumValidQuantity(): int
    {
        $min = $this->min_order_quantity ?? 1;
        if ($this->order_multiple !== null) {
            $min = (int) (ceil($min / $this->order_multiple) * $this->order_multiple);
        }

        return max(1, $min);
    }

    public function getIsPurchasableAttribute(): bool
    {
        return $this->isPurchasable();
    }

    public function getMinimumValidQuantityAttribute(): int
    {
        return $this->minimumValidQuantity();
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
