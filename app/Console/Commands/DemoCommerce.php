<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductImage;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\StoreSettings;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Store presentation mode: one command prepares the complete store for
 * showing to the establishment owner — sales mode, prices and stock,
 * pickup, cash on delivery and bank transfer.
 *
 * Isolation contract (ADR-017): presentation NEVER writes generated
 * prices or stock onto merchant products. Enabling syncs isolated
 * presentation copies (`is_presentation=true`,
 * `presentation_source_id` -> merchant product) that mirror the
 * published catalog; the storefront shows the copies while presentation
 * is active and merchant rows otherwise. Orders/inquiries placed during
 * presentation are flagged `is_presentation` and reserve stock only on
 * the copies. Merchant settings are snapshotted before enabling and
 * restored exactly on `--off`; stopping presentation deletes nothing
 * and never reverts an owner edit. Blocked in production.
 */
class DemoCommerce extends Command
{
    protected $signature = 'shmri:presentation {--off : إيقاف وضع العرض واستعادة إعدادات المؤسسة}';

    protected $aliases = ['shmri:demo-commerce'];

    protected $description = 'تجهيز المتجر كاملًا للعرض بنسخ معزولة: بيع وأسعار ومخزون ودفع عند الاستلام وتحويل بنكي';

    private const PRESENTATION_STOCK_TARGET = 50;

    /** Settings keys presentation overrides; snapshotted and restored. */
    private const SNAPSHOT_KEYS = [
        'mode', 'sales_enabled', 'pickup_enabled', 'cod_enabled',
        'bank_transfer_enabled', 'bank_transfer_instructions',
        'fake_payment_enabled', 'demo_commerce_enabled',
    ];

    public function handle(StoreSettings $settings, InventoryService $inventory): int
    {
        if (app()->environment('production')) {
            $this->error('وضع العرض محجوب في الإنتاج؛ فعّله على بيئة العرض المحلية.');

            return self::FAILURE;
        }

        return $this->option('off')
            ? $this->disable($settings, $inventory)
            : $this->enable($settings, $inventory);
    }

    private function enable(StoreSettings $settings, InventoryService $inventory): int
    {
        $legacy = $this->cleanLegacyPresentationData($inventory);

        // Snapshot merchant settings once; re-running while already in
        // presentation must keep the original snapshot.
        if (! $settings->demoCommerceEnabled() || ! $settings->get('presentation_snapshot')) {
            $snapshot = [];
            foreach (self::SNAPSHOT_KEYS as $key) {
                $snapshot[$key] = $settings->get($key);
            }
            $settings->update(['presentation_snapshot' => (string) json_encode($snapshot)]);
        }

        $synced = 0;
        $sourceIds = [];
        Product::query()->merchantPublished()->orderBy('id')
            ->each(function (Product $source) use ($inventory, &$synced, &$sourceIds): void {
                $sourceIds[] = $source->id;
                $this->syncPresentationCopy($source, $inventory);
                $synced++;
            });

        // Copies whose source left the published catalog are hidden,
        // never deleted (presentation orders may reference them).
        $hidden = Product::query()->presentation()
            ->whereNotNull('presentation_source_id')
            ->whereNotIn('presentation_source_id', $sourceIds === [] ? [0] : $sourceIds)
            ->where('status', 'published')
            ->update(['status' => 'draft']);

        $settings->update([
            'mode' => 'sales',
            'sales_enabled' => true,
            'fake_payment_enabled' => false,
            'pickup_enabled' => true,
            'cod_enabled' => true,
            'bank_transfer_enabled' => true,
            'bank_transfer_instructions' => $settings->get('bank_transfer_instructions')
                ?: 'بعد تأكيد الطلب سيتواصل معك فريق المؤسسة لتزويدك ببيانات التحويل وإتمام عملية الشراء.',
            'demo_commerce_enabled' => true,
        ]);

        app(AuditLogger::class)->log('store.presentation_enabled', null, null, [
            'presentation_copies_synced' => $synced,
            'presentation_copies_hidden' => $hidden,
            'legacy_prices_reverted' => $legacy['prices_reverted'],
            'legacy_stock_reversed' => $legacy['stock_reversed'],
        ]);

        $this->info('المتجر جاهز للعرض: سلة وشراء ودفع عند الاستلام وتحويل بنكي وتتبع طلبات.');
        $this->line('بيانات العرض معزولة في نسخ مستقلة؛ أسعار ومخزون المؤسسة لم تُمس.');
        $this->line('للإيقاف واستعادة إعدادات المؤسسة: php artisan shmri:presentation --off');

        return self::SUCCESS;
    }

    private function disable(StoreSettings $settings, InventoryService $inventory): int
    {
        $legacy = $this->cleanLegacyPresentationData($inventory);

        $snapshot = json_decode((string) $settings->get('presentation_snapshot'), true);
        if (is_array($snapshot) && $snapshot !== []) {
            $restore = array_intersect_key($snapshot, array_flip(self::SNAPSHOT_KEYS));
            $restore['demo_commerce_enabled'] = false;
            $settings->update([...$restore, 'presentation_snapshot' => null]);
        } else {
            // No snapshot (legacy enable): safe inquiry defaults.
            $settings->update([
                'mode' => 'inquiry',
                'sales_enabled' => false,
                'fake_payment_enabled' => false,
                'cod_enabled' => false,
                'bank_transfer_enabled' => false,
                'demo_commerce_enabled' => false,
                'presentation_snapshot' => null,
            ]);
        }

        app(AuditLogger::class)->log('store.presentation_disabled', null, null, [
            'settings_restored_from_snapshot' => is_array($snapshot) && $snapshot !== [],
            'legacy_prices_reverted' => $legacy['prices_reverted'],
            'legacy_stock_reversed' => $legacy['stock_reversed'],
        ]);

        $this->info('أُوقف وضع العرض واستُعيدت إعدادات المؤسسة كما كانت. الطلبات والبيانات محفوظة كما هي.');

        return self::SUCCESS;
    }

    /**
     * Mirror one merchant product into its isolated presentation copy.
     * Descriptive/PIM/image fields follow the merchant product; the copy
     * price is the merchant approved price when one exists, otherwise a
     * generated presentation price — unless the owner edited the copy
     * price, which is always preserved. Copy stock is topped up through
     * InventoryService on the copy only.
     */
    private function syncPresentationCopy(Product $source, InventoryService $inventory): Product
    {
        $copy = Product::withTrashed()
            ->where('presentation_source_id', $source->id)
            ->first();

        $specs = is_array($source->specifications) ? $source->specifications : [];
        unset($specs['demo_price']);

        $attributes = [
            'category_id' => $source->category_id,
            'name' => $source->name,
            'short_description' => $source->short_description,
            'description' => $source->description,
            'specifications' => $specs === [] ? null : $specs,
            'unit_label' => $source->hasApprovedSaleUnit() ? $source->unit_label : 'وحدة',
            'currency' => $source->currency,
            'low_stock_threshold' => $source->low_stock_threshold,
            'image_path' => $source->image_path,
            'status' => 'published',
            'is_featured' => $source->is_featured,
            'published_at' => $source->published_at ?? now(),
            'meta_title' => $source->meta_title,
            'meta_description' => $source->meta_description,
            'is_presentation' => true,
            'presentation_source_id' => $source->id,
            'size_label' => $source->size_label,
            'color_label' => $source->color_label,
            'pack_quantity' => $source->pack_quantity,
            'price_unit_label' => $source->price_unit_label,
            'min_order_quantity' => $source->min_order_quantity,
            'order_multiple' => $source->order_multiple,
            'stock_tracked' => true,
        ];

        $merchantPriced = $source->price_type === 'fixed'
            && $source->price !== null
            && Money::toMinor((string) $source->price) > 0;

        if ($merchantPriced) {
            $attributes['price_type'] = 'fixed';
            $attributes['price'] = (string) $source->price;
            $attributes['presentation_price'] = null;
        } elseif ($copy !== null && $this->ownerEditedCopyPrice($copy)) {
            // Preserve the owner's edit on the copy untouched.
            $attributes['price_type'] = $copy->price_type;
            $attributes['price'] = $copy->price !== null ? (string) $copy->price : null;
            $attributes['presentation_price'] = $copy->presentation_price !== null
                ? (string) $copy->presentation_price : null;
        } else {
            $generated = number_format(25 + ($source->id % 8) * 5, 2, '.', '');
            $attributes['price_type'] = 'fixed';
            $attributes['price'] = $generated;
            $attributes['presentation_price'] = $generated;
        }

        if ($copy === null) {
            $copy = Product::query()->create([
                ...$attributes,
                'sku' => $this->uniqueCopySku($source),
                'slug' => $this->uniqueCopySlug($source),
                'stock_quantity' => 0,
                'reserved_quantity' => 0,
            ]);
        } else {
            if ($copy->trashed()) {
                $copy->restore();
            }
            $copy->update($attributes);
        }

        // Mirror the gallery (same media paths; rows belong to the copy).
        $sourceImages = $source->images()->get();
        foreach ($sourceImages as $image) {
            ProductImage::query()->updateOrCreate(
                ['product_id' => $copy->id, 'image_path' => $image->image_path],
                ['alt_text' => $image->alt_text, 'sort_order' => $image->sort_order],
            );
        }
        $copy->images()
            ->whereNotIn('image_path', $sourceImages->pluck('image_path')->all() ?: [''])
            ->delete();

        $copy->refresh();
        if ($copy->availableQuantity() < self::PRESENTATION_STOCK_TARGET) {
            $inventory->adjust(
                $copy,
                self::PRESENTATION_STOCK_TARGET - $copy->availableQuantity(),
                null,
                'تهيئة مخزون نسخة العرض',
                'presentation',
            );
        }

        return $copy->refresh();
    }

    private function ownerEditedCopyPrice(Product $copy): bool
    {
        // Only a generated price can be owner-edited on the copy: it no
        // longer equals the recorded generated amount. A copy that
        // mirrored a merchant price follows the merchant product again.
        return $copy->presentation_price !== null
            && ($copy->price === null
                || Money::toMinor((string) $copy->price)
                    !== Money::toMinor((string) $copy->presentation_price));
    }

    private function uniqueCopySku(Product $source): string
    {
        $base = 'PRES-'.$source->sku;
        if (strlen($base) > 80) {
            $base = substr($base, 0, 71).'-'.substr(hash('sha256', $source->sku), 0, 8);
        }
        $sku = $base;
        $suffix = 1;
        while (Product::withTrashed()->where('sku', $sku)->exists()) {
            $sku = substr($base, 0, 74).'-'.(++$suffix).'-'.$source->id;
        }

        return $sku;
    }

    private function uniqueCopySlug(Product $source): string
    {
        $base = Str::limit($source->slug, 170, '').'-presentation';
        $slug = $base;
        $suffix = 1;
        while (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$suffix).'-'.$source->id;
        }

        return $slug;
    }

    /**
     * Clean data written by the pre-isolation presentation command,
     * which priced/stocked merchant rows directly (specifications
     * `demo_price=true`, stock movements reference `demo-commerce`).
     * A generated price is reverted only while it still equals the
     * generated amount; an owner-edited price is kept and only the
     * marker is removed. Generated stock is reversed in full through
     * InventoryService only when the full generated amount is still
     * available, so owner stock is never eaten; otherwise it is left
     * and reported. Idempotent.
     *
     * @return array{prices_reverted: int, stock_reversed: int}
     */
    private function cleanLegacyPresentationData(InventoryService $inventory): array
    {
        $pricesReverted = 0;
        $stockReversed = 0;

        Product::query()->merchant()->orderBy('id')->each(
            function (Product $product) use ($inventory, &$pricesReverted, &$stockReversed): void {
                $specs = is_array($product->specifications) ? $product->specifications : [];
                if (($specs['demo_price'] ?? false) === true) {
                    unset($specs['demo_price']);
                    $generated = number_format(25 + ($product->id % 8) * 5, 2, '.', '');
                    $untouched = $product->price_type === 'fixed'
                        && $product->price !== null
                        && Money::toMinor((string) $product->price)
                            === Money::toMinor($generated);
                    $product->update($untouched
                        ? ['price_type' => 'inquiry', 'price' => null, 'specifications' => $specs === [] ? null : $specs]
                        : ['specifications' => $specs === [] ? null : $specs]);
                    if ($untouched) {
                        $pricesReverted++;
                    }
                }

                $generatedStock = (int) DB::table('stock_movements')
                    ->where('product_id', $product->id)
                    ->whereIn('reference', ['demo-commerce', 'demo-commerce-reversal'])
                    ->sum('quantity_delta');
                if ($generatedStock > 0) {
                    $product->refresh();
                    if ($product->availableQuantity() >= $generatedStock) {
                        $inventory->adjust(
                            $product,
                            -$generatedStock,
                            null,
                            'عكس مخزون عرض قديم قبل عزل بيانات العرض',
                            'demo-commerce-reversal',
                        );
                        $stockReversed++;
                    } else {
                        $this->warn('مخزون عرض قديم على «'.$product->name.'» لم يُعكس كاملًا لأن المتاح أقل من المولّد؛ راجعه من حركات المخزون.');
                    }
                }
            }
        );

        return ['prices_reverted' => $pricesReverted, 'stock_reversed' => $stockReversed];
    }
}
