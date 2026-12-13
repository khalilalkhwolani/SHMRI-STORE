<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Exports merchant categories, products (with structured PIM fields),
 * gallery images and public media files into a self-contained ZIP for
 * reliable deployment to staging/hosting. Presentation/demo records are
 * never exported, so a bundle can never carry generated prices, stock,
 * orders or customers into another environment.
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

        // Hierarchy travels as parent_slug (null for a main category)
        // so a bundle restores the tree on the target environment.
        $categoryRows = Category::query()->merchant()
            ->orderBy('sort_order')
            ->get(['id', 'parent_id', 'name', 'slug', 'description', 'sort_order', 'is_active']);
        $slugById = $categoryRows->pluck('slug', 'id');
        $categories = $categoryRows
            ->map(fn (Category $category): array => [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_slug' => $category->parent_id !== null ? ($slugById[$category->parent_id] ?? null) : null,
                'description' => $category->description,
                'sort_order' => $category->sort_order,
                'is_active' => (bool) $category->is_active,
            ])
            ->all();

        $products = Product::query()->merchant()
            ->with(['category:id,slug', 'images' => fn ($q) => $q->orderBy('sort_order'), 'saleUnits'])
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
                    'size_label' => $product->size_label,
                    'color_label' => $product->color_label,
                    'pack_quantity' => $product->pack_quantity,
                    'price_unit_label' => $product->price_unit_label,
                    'min_order_quantity' => $product->min_order_quantity,
                    'order_multiple' => $product->order_multiple,
                    'stock_tracked' => (bool) $product->stock_tracked,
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
                    // ADR-020 sale units travel with the product.
                    'sale_units' => $product->saleUnits->map(fn ($unit): array => [
                        'name' => $unit->name,
                        'kind' => $unit->kind,
                        'price' => $unit->price !== null ? (string) $unit->price : null,
                        'conversion_factor' => $unit->conversion_factor,
                        'contains_label' => $unit->contains_label,
                        'min_order_quantity' => $unit->min_order_quantity,
                        'order_multiple' => $unit->order_multiple,
                        'is_available' => (bool) $unit->is_available,
                        'is_default' => (bool) $unit->is_default,
                        'pending_approval' => (bool) $unit->pending_approval,
                        'sort_order' => $unit->sort_order,
                    ])->all(),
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
            // v3 adds categories[].parent_slug (hierarchy, ADR-019);
            // v4 adds products[].sale_units (ADR-020). The importer
            // still accepts v2/v3 bundles without them.
            'format_version' => 4,
            'exported_at' => now()->toIso8601String(),
            'categories' => $categories,
            'products' => $products,
        ];
        $zip->addFromString('catalog.json', (string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $zip->addFromString('README-IMPORT-AR.txt', self::importInstructions());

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

    private static function importInstructions(): string
    {
        return <<<'TXT'
        حزمة كتالوج مؤسسة سعود الشمري للبلاستيك
        ======================================

        المحتوى: catalog.json (التصنيفات والمنتجات ومواصفاتها) ومجلد media
        (صور المنتجات الفعلية). لا تحتوي الحزمة أي بيانات عرض أو طلبات أو عملاء.

        الاستيراد على بيئة جديدة أو قائمة:
          php artisan shmri:import-catalog <مسار-الحزمة.zip>

        - الاستيراد الافتراضي إنشاء فقط: المنتجات الموجودة (بنفس SKU) تُتخطى،
          فلا تُمس تعديلات المالك ولا الأسعار ولا الأرصدة ولا الصور.
        - لإعادة استيراد آمنة بعد تحديث الحزمة أعد الأمر نفسه؛ العملية
          idempotent ولا تكرر منتجات أو صورًا.
        - خيار --overwrite يزامن الوصف والمواصفات فقط للمنتجات الموجودة،
          ويحمي دائمًا: السعر ونوعه، رصيد المخزون، الصورة الرئيسية،
          حالة النشر، وتفعيل التصنيف.
        - في بيئة الإنتاج يلزم تمرير --confirm-production صراحة.
        - بعد الاستيراد راجع الأسعار ووحدات البيع والمخزون من لوحة الإدارة
          قبل تفعيل البيع؛ المنتجات بسعر استفسار لا تُشترى مباشرة.
        TXT;
    }
}
