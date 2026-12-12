<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Exports all categories, products, gallery images and public media files into
 * a self-contained ZIP archive for reliable deployment to staging/hosting.
 */
class ExportCatalogBundle extends Command
{
    protected $signature = 'shmri:export-catalog
        {output? : Output ZIP path (default: storage/app/private/catalog-exports/shmri-catalog-bundle.zip)}';

    protected $description = 'Package catalog categories, products and actual media files into a portable ZIP bundle';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('امتداد PHP zip غير متوفر.');

            return self::FAILURE;
        }

        $output = (string) ($this->argument('output') ?: storage_path('app/private/catalog-exports/shmri-catalog-bundle.zip'));
        $dir = dirname($output);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error('تعذر إنشاء مجلد التصدير: '.$dir);

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $missing = [];
        $mediaFiles = [];

        $categories = Category::query()
            ->orderBy('sort_order')
            ->get(['name', 'slug', 'description', 'sort_order', 'is_active'])
            ->toArray();

        $products = Product::query()
            ->with(['category:id,slug', 'images' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('id')
            ->get()
            ->map(function (Product $product) use ($disk, &$missing, &$mediaFiles): array {
                if ($product->image_path) {
                    if ($disk->exists($product->image_path)) {
                        $mediaFiles[$product->image_path] = true;
                    } else {
                        $missing[] = "product {$product->sku}: {$product->image_path}";
                    }
                }

                $gallery = [];
                foreach ($product->images as $img) {
                    if ($disk->exists($img->image_path)) {
                        $mediaFiles[$img->image_path] = true;
                        $gallery[] = [
                            'image_path' => $img->image_path,
                            'alt_text' => $img->alt_text,
                            'sort_order' => $img->sort_order,
                        ];
                    } else {
                        $missing[] = "product_image {$product->sku}: {$img->image_path}";
                    }
                }

                return [
                    'sku' => $product->sku,
                    'category_slug' => $product->category?->slug,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'short_description' => $product->short_description,
                    'description' => $product->description,
                    'specifications' => $product->specifications,
                    'unit_label' => $product->unit_label,
                    'price' => $product->price !== null ? (string) $product->price : null,
                    'currency' => $product->currency,
                    'price_type' => $product->price_type,
                    'stock_quantity' => $product->stock_quantity,
                    'low_stock_threshold' => $product->low_stock_threshold,
                    'image_path' => $product->image_path,
                    'status' => $product->status,
                    'is_featured' => $product->is_featured,
                    'published_at' => $product->published_at?->toIso8601String(),
                    'meta_title' => $product->meta_title,
                    'meta_description' => $product->meta_description,
                    'images' => $gallery,
                ];
            })
            ->all();

        if ($missing !== []) {
            $this->error('توجد مسارات صور في قاعدة البيانات غير موجودة على القرص:');
            foreach ($missing as $item) {
                $this->line(' - '.$item);
            }

            return self::FAILURE;
        }

        $zip = new ZipArchive;
        if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error('تعذر إنشاء ملف الحزمة: '.$output);

            return self::FAILURE;
        }

        $manifest = [
            'exported_at' => now()->toIso8601String(),
            'categories' => $categories,
            'products' => $products,
        ];
        $zip->addFromString('catalog.json', (string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        foreach (array_keys($mediaFiles) as $relativePath) {
            $bytes = $disk->get($relativePath);
            if ($bytes !== null) {
                $zip->addFromString('media/'.ltrim($relativePath, '/'), $bytes);
            }
        }

        $zip->close();

        $this->info(sprintf(
            'تم تصدير الحزمة بنجاح إلى %s (%d تصنيف، %d منتج، %d ملف صورة).',
            $output,
            count($categories),
            count($products),
            count($mediaFiles),
        ));

        return self::SUCCESS;
    }
}
