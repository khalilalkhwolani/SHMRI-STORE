<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Restores a portable catalog ZIP bundle (created by shmri:export-catalog)
 * onto a target staging or hosting environment, verifying every media file.
 */
class ImportCatalogBundle extends Command
{
    protected $signature = 'shmri:import-catalog
        {bundle : Path to the exported ZIP bundle}
        {--overwrite : Update existing products matched by SKU}
        {--confirm-production : Explicitly allow running in production}';

    protected $description = 'Import catalog categories, products and media files from a portable ZIP bundle';

    public function handle(): int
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
        if (! is_array($manifest) || ! isset($manifest['products'])) {
            $zip->close();
            $this->error('ملف catalog.json داخل الحزمة غير صالح.');

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $copiedFiles = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (! is_string($entryName) || ! str_starts_with($entryName, 'media/') || str_ends_with($entryName, '/')) {
                continue;
            }
            $relative = substr($entryName, strlen('media/'));
            if ($relative === '' || str_contains($relative, '..')) {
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

        DB::transaction(function () use ($manifest, $disk, $overwrite, &$created, &$updated, &$skipped): void {
            $categoryMap = [];
            foreach ($manifest['categories'] ?? [] as $cat) {
                $record = Category::withTrashed()->firstOrCreate(
                    ['slug' => $cat['slug']],
                    [
                        'name' => $cat['name'],
                        'description' => $cat['description'] ?? null,
                        'sort_order' => $cat['sort_order'] ?? 0,
                        'is_active' => (bool) ($cat['is_active'] ?? false),
                    ],
                );
                if ($record->trashed()) {
                    $record->restore();
                }
                $categoryMap[$cat['slug']] = $record->id;
            }

            foreach ($manifest['products'] as $item) {
                if (! empty($item['image_path']) && ! $disk->exists($item['image_path'])) {
                    throw new \RuntimeException('ملف الصورة مفقود بعد الاستخراج: '.$item['image_path']);
                }

                $existing = Product::withTrashed()->where('sku', $item['sku'])->first();
                if ($existing && ! $overwrite) {
                    $skipped++;

                    continue;
                }

                $payload = [
                    'category_id' => $item['category_slug'] ? ($categoryMap[$item['category_slug']] ?? null) : null,
                    'name' => $item['name'],
                    'slug' => $item['slug'],
                    'short_description' => $item['short_description'] ?? null,
                    'description' => $item['description'] ?? null,
                    'specifications' => $item['specifications'] ?? null,
                    'unit_label' => $item['unit_label'] ?? 'قطعة',
                    'price' => $item['price'] ?? null,
                    'currency' => $item['currency'] ?? 'SAR',
                    'price_type' => $item['price_type'] ?? 'inquiry',
                    'stock_quantity' => $item['stock_quantity'] ?? 0,
                    'low_stock_threshold' => $item['low_stock_threshold'] ?? 5,
                    'image_path' => $item['image_path'] ?? null,
                    'status' => $item['status'] ?? 'draft',
                    'is_featured' => (bool) ($item['is_featured'] ?? false),
                    'published_at' => $item['published_at'] ?? null,
                    'meta_title' => $item['meta_title'] ?? null,
                    'meta_description' => $item['meta_description'] ?? null,
                ];

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($payload);
                    $product = $existing;
                    $updated++;
                } else {
                    $product = Product::query()->create([...$payload, 'sku' => $item['sku']]);
                    $created++;
                }

                foreach ($item['images'] ?? [] as $img) {
                    if (! $disk->exists($img['image_path'])) {
                        throw new \RuntimeException('ملف صورة المعرض مفقود: '.$img['image_path']);
                    }
                    ProductImage::query()->updateOrCreate(
                        ['product_id' => $product->id, 'image_path' => $img['image_path']],
                        ['alt_text' => $img['alt_text'] ?? null, 'sort_order' => $img['sort_order'] ?? 0],
                    );
                }
            }
        });

        app(AuditLogger::class)->log('catalog.bundle_imported', null, null, [
            'copied_files' => $copiedFiles,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        $this->info("تم استيراد الحزمة: {$copiedFiles} ملف صورة، {$created} منتج جديد، {$updated} محدّث، {$skipped} متخطى.");

        return self::SUCCESS;
    }
}
