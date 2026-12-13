<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSaleUnit;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Restores a portable catalog ZIP bundle (created by shmri:export-catalog)
 * onto a target staging or hosting environment, verifying every media file.
 *
 * Safety contract:
 * - Presentation/demo records are refused outright, in every environment,
 *   so generated prices/stock can never be imported into production.
 * - Default is create-only by SKU: re-importing is idempotent and never
 *   touches owner edits, prices, balances or images.
 * - `--overwrite` syncs descriptive fields only (name, descriptions,
 *   specifications, meta, featured). Price/price type, stock balance,
 *   main image, publish status and category activation are always
 *   protected; structured PIM/unit fields are filled only when empty.
 * - Existing media files on disk are never overwritten; gallery rows are
 *   added, never updated or deleted.
 * - A new product's opening balance goes through InventoryService so a
 *   stock movement records it; reserved stock is never imported.
 */
class ImportCatalogBundle extends Command
{
    protected $signature = 'shmri:import-catalog
        {bundle : Path to the exported ZIP bundle}
        {--overwrite : Sync descriptive fields of existing products (prices, stock, images and publish state stay protected)}
        {--confirm-production : Explicitly allow running in production}';

    protected $description = 'Import catalog categories, products and media files from a portable ZIP bundle';

    public function handle(InventoryService $inventory): int
    {
        if (app()->environment('production') && ! $this->option('confirm-production')) {
            $this->error('رفض: مرّر --confirm-production صراحة عند الاستيراد في بيئة الإنتاج.');

            return self::FAILURE;
        }

        $bundle = (string) $this->argument('bundle');
        if (! is_file($bundle)) {
            $this->error('ملف الحزمة غير موجود: '.$bundle);

            return self::FAILURE;
        }

        $zip = new ZipArchive;
        if ($zip->open($bundle) !== true) {
            $this->error('تعذر فتح ملف ZIP: '.$bundle);

            return self::FAILURE;
        }

        $rawManifest = $zip->getFromName('catalog.json');
        $manifest = is_string($rawManifest) ? json_decode($rawManifest, true) : null;
        if (! is_array($manifest) || ! isset($manifest['products']) || ! is_array($manifest['products'])) {
            $zip->close();
            $this->error('ملف catalog.json داخل الحزمة غير صالح.');

            return self::FAILURE;
        }

        $presentationRecords = $this->presentationRecordsIn($manifest);
        if ($presentationRecords !== []) {
            $zip->close();
            $this->error('رفض: الحزمة تحتوي بيانات عرض لا تُستورد أبدًا: '.implode('، ', $presentationRecords));

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $copiedFiles = 0;
        $keptFiles = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (! is_string($entryName) || ! str_starts_with($entryName, 'media/') || str_ends_with($entryName, '/')) {
                continue;
            }
            $relative = substr($entryName, strlen('media/'));
            if ($relative === '' || str_contains($relative, '..')) {
                continue;
            }
            if ($disk->exists($relative)) {
                // Never overwrite a media file already on disk: it may be
                // an owner-replaced image at the same path.
                $keptFiles++;

                continue;
            }
            $contents = $zip->getFromIndex($i);
            if ($contents !== false) {
                $disk->put($relative, $contents);
                $copiedFiles++;
            }
        }
        $zip->close();

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $overwrite = (bool) $this->option('overwrite');

        DB::transaction(function () use ($manifest, $disk, $overwrite, $inventory, &$created, &$updated, &$skipped): void {
            $categoryMap = [];
            foreach ($manifest['categories'] ?? [] as $cat) {
                $record = Category::withTrashed()->firstOrCreate(
                    ['slug' => $cat['slug']],
                    [
                        'name' => $cat['name'],
                        'description' => $cat['description'] ?? null,
                        'sort_order' => $cat['sort_order'] ?? 0,
                        'is_active' => (bool) ($cat['is_active'] ?? false),
                        'is_presentation' => false,
                    ],
                );
                if ($record->trashed()) {
                    $record->restore();
                }
                if ($overwrite && ! $record->wasRecentlyCreated) {
                    // Descriptive sync only; activation stays the owner's.
                    $record->update([
                        'name' => $cat['name'],
                        'description' => $cat['description'] ?? $record->description,
                        'sort_order' => $cat['sort_order'] ?? $record->sort_order,
                    ]);
                }
                $categoryMap[$cat['slug']] = $record->id;
            }

            // Second pass: restore the hierarchy (parent_slug, bundle
            // v3; absent in v2). Create-only by default — an existing
            // parent set by the owner is never changed; --overwrite
            // syncs the parent as descriptive structure. A parent that
            // is missing from the bundle or is itself a subcategory is
            // skipped, leaving the category at root level.
            foreach ($manifest['categories'] ?? [] as $cat) {
                $parentSlug = $cat['parent_slug'] ?? null;
                if (! is_string($parentSlug) || $parentSlug === '' || $parentSlug === $cat['slug']) {
                    continue;
                }
                $parentId = $categoryMap[$parentSlug] ?? null;
                if ($parentId === null) {
                    continue;
                }
                $record = Category::query()->find($categoryMap[$cat['slug']]);
                $parent = Category::query()->find($parentId);
                if ($record === null || $parent === null || $parent->parent_id !== null
                    || $record->children()->exists()) {
                    continue;
                }
                if ($record->parent_id === null || $overwrite) {
                    if ((int) $record->parent_id !== (int) $parentId) {
                        $record->update(['parent_id' => $parentId]);
                    }
                }
            }

            foreach ($manifest['products'] as $item) {
                if (! empty($item['image_path']) && ! $disk->exists($item['image_path'])) {
                    throw new \RuntimeException('ملف الصورة مفقود بعد الاستخراج: '.$item['image_path']);
                }

                $existing = Product::withTrashed()->where('sku', $item['sku'])->first();
                if ($existing !== null && $existing->is_presentation) {
                    throw new \RuntimeException('رفض: SKU يطابق سجل عرض موجود: '.$item['sku']);
                }
                if ($existing && ! $overwrite) {
                    $skipped++;
                    $this->syncGallery($existing, $item, $disk);
                    $this->syncSaleUnits($existing, $item);

                    continue;
                }

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($this->overwritePayload($existing, $item, $categoryMap));
                    $product = $existing;
                    $updated++;
                } else {
                    $product = Product::query()->create([
                        ...$this->createPayload($item, $categoryMap),
                        'sku' => $item['sku'],
                        'stock_quantity' => 0,
                        'reserved_quantity' => 0,
                        'is_presentation' => false,
                    ]);
                    $openingStock = (int) ($item['stock_quantity'] ?? 0);
                    if ($openingStock > 0) {
                        $inventory->adjust(
                            $product,
                            $openingStock,
                            null,
                            'رصيد افتتاحي من استيراد حزمة الكتالوج',
                            'catalog-import',
                        );
                    }
                    $created++;
                }

                $this->syncGallery($product, $item, $disk);
                $this->syncSaleUnits($product, $item);
            }
        });

        app(AuditLogger::class)->log('catalog.bundle_imported', null, null, [
            'copied_files' => $copiedFiles,
            'kept_existing_files' => $keptFiles,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'overwrite' => $overwrite,
        ]);

        $this->info("تم استيراد الحزمة: {$copiedFiles} ملف صورة جديد، {$keptFiles} ملف موجود محفوظ، {$created} منتج جديد، {$updated} محدّث، {$skipped} متخطى.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    private function presentationRecordsIn(array $manifest): array
    {
        $found = [];
        foreach ($manifest['categories'] ?? [] as $cat) {
            if (($cat['is_presentation'] ?? false) === true || ($cat['slug'] ?? null) === 'demo-category') {
                $found[] = 'تصنيف '.($cat['slug'] ?? '?');
            }
        }
        foreach ($manifest['products'] as $item) {
            $sku = (string) ($item['sku'] ?? '');
            $specs = is_array($item['specifications'] ?? null) ? $item['specifications'] : [];
            if (($item['is_presentation'] ?? false) === true
                || str_starts_with($sku, 'DEMO-')
                || str_starts_with($sku, 'PRES-')
                || ($specs['demo_price'] ?? false) === true) {
                $found[] = 'منتج '.$sku;
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $categoryMap
     * @return array<string, mixed>
     */
    private function createPayload(array $item, array $categoryMap): array
    {
        $slug = (string) ($item['slug'] ?? Str::slug((string) $item['sku']));
        if (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = Str::limit($slug, 160, '').'-'.Str::slug((string) $item['sku']);
        }

        return [
            'category_id' => ! empty($item['category_slug']) ? ($categoryMap[$item['category_slug']] ?? null) : null,
            'name' => $item['name'],
            'slug' => $slug,
            'short_description' => $item['short_description'] ?? null,
            'description' => $item['description'] ?? null,
            'specifications' => $item['specifications'] ?? null,
            'unit_label' => $item['unit_label'] ?? 'قطعة',
            'size_label' => $item['size_label'] ?? null,
            'color_label' => $item['color_label'] ?? null,
            'pack_quantity' => $item['pack_quantity'] ?? null,
            'price_unit_label' => $item['price_unit_label'] ?? null,
            'min_order_quantity' => $item['min_order_quantity'] ?? null,
            'order_multiple' => $item['order_multiple'] ?? null,
            'stock_tracked' => (bool) ($item['stock_tracked'] ?? true),
            'price' => $item['price'] ?? null,
            'currency' => $item['currency'] ?? 'SAR',
            'price_type' => $item['price_type'] ?? 'inquiry',
            'low_stock_threshold' => $item['low_stock_threshold'] ?? 5,
            'image_path' => $item['image_path'] ?? null,
            'status' => $item['status'] ?? 'draft',
            'is_featured' => (bool) ($item['is_featured'] ?? false),
            'published_at' => $item['published_at'] ?? null,
            'meta_title' => $item['meta_title'] ?? null,
            'meta_description' => $item['meta_description'] ?? null,
        ];
    }

    /**
     * Descriptive sync for `--overwrite`. Commercial/owner fields are
     * protected: price, price type, stock, main image (filled only when
     * missing), publish status, slug and category (filled only when
     * missing). Structured PIM/unit fields fill only when empty or a
     * placeholder, so owner configuration is never overwritten.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $categoryMap
     * @return array<string, mixed>
     */
    private function overwritePayload(Product $existing, array $item, array $categoryMap): array
    {
        $payload = [
            'name' => $item['name'],
            'short_description' => $item['short_description'] ?? $existing->short_description,
            'description' => $item['description'] ?? $existing->description,
            'specifications' => $item['specifications'] ?? $existing->specifications,
            'is_featured' => (bool) ($item['is_featured'] ?? $existing->is_featured),
            'meta_title' => $item['meta_title'] ?? $existing->meta_title,
            'meta_description' => $item['meta_description'] ?? $existing->meta_description,
        ];

        if ($existing->category_id === null && ! empty($item['category_slug'])) {
            $payload['category_id'] = $categoryMap[$item['category_slug']] ?? null;
        }
        if (empty($existing->image_path) && ! empty($item['image_path'])) {
            $payload['image_path'] = $item['image_path'];
        }
        if (! $existing->hasApprovedSaleUnit() && ! empty($item['unit_label'])) {
            $payload['unit_label'] = $item['unit_label'];
        }
        foreach (['size_label', 'color_label', 'pack_quantity', 'price_unit_label', 'min_order_quantity', 'order_multiple'] as $field) {
            if ($existing->{$field} === null && ($item[$field] ?? null) !== null) {
                $payload[$field] = $item[$field];
            }
        }

        return $payload;
    }

    /**
     * Sale units are added only (by name); existing units keep owner
     * price/factor/approval edits, exactly like gallery rows.
     */
    private function syncSaleUnits(Product $product, array $item): void
    {
        foreach ($item['sale_units'] ?? [] as $unit) {
            if (empty($unit['name'])) {
                continue;
            }
            ProductSaleUnit::query()->firstOrCreate(
                ['product_id' => $product->id, 'name' => $unit['name']],
                [
                    'kind' => $unit['kind'] ?? null,
                    'price' => $unit['price'] ?? null,
                    'conversion_factor' => $unit['conversion_factor'] ?? null,
                    'contains_label' => $unit['contains_label'] ?? null,
                    'min_order_quantity' => $unit['min_order_quantity'] ?? null,
                    'order_multiple' => $unit['order_multiple'] ?? null,
                    'is_available' => (bool) ($unit['is_available'] ?? true),
                    'is_default' => (bool) ($unit['is_default'] ?? false),
                    'pending_approval' => (bool) ($unit['pending_approval'] ?? false),
                    'sort_order' => $unit['sort_order'] ?? 0,
                ],
            );
        }
    }

    /** Gallery rows are added only; existing rows keep owner alt/order. */
    private function syncGallery(Product $product, array $item, mixed $disk): void
    {
        foreach ($item['images'] ?? [] as $img) {
            if (! $disk->exists($img['image_path'])) {
                throw new \RuntimeException('ملف صورة المعرض مفقود: '.$img['image_path']);
            }
            ProductImage::query()->firstOrCreate(
                ['product_id' => $product->id, 'image_path' => $img['image_path']],
                ['alt_text' => $img['alt_text'] ?? null, 'sort_order' => $img['sort_order'] ?? 0],
            );
        }
    }
}
