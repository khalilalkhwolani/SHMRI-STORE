<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Imports the initial catalog from owner-provided product photos.
 *
 * Safety contract:
 * - Default: creates DRAFT products only (inquiry price, unknown/untracked
 *   stock, structured PIM fields only where the manifest states them).
 *   Nothing is published to the public storefront and no price/spec is invented.
 * - With explicit --publish: imported products are published and their categories
 *   activated, still inquiry-priced with no invented stock. Existing products keep
 *   every owner-edited field; only status changes and import-generated draft
 *   labels are cleaned.
 * - Idempotent by SKU key and CREATE-ONLY for fields/files: re-running never
 *   duplicates products or categories and never overwrites owner edits.
 * - Photo files are read from a local folder, optimized onto a clean 1:1 square
 *   white canvas without upscaling (max 1200px, JPEG q88) into the public disk,
 *   while untouched originals are archived on the private disk.
 */
class ImportInitialCatalog extends Command
{
    protected $signature = 'shmri:import-initial-catalog
        {--path= : Folder containing the product photos (default: STORE_INITIAL_CATALOG_PATH)}
        {--manifest= : Manifest JSON path (default: database/seeders/data/initial-catalog.json)}
        {--publish : Publish imported products and activate their categories (inquiry price, no invented stock)}
        {--confirm-production : Explicitly allow running in production}';

    protected $description = 'Import initial products from local product photos (draft by default, --publish to publish, idempotent)';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('confirm-production')) {
            $this->error('رفض: الاستيراد لا يعمل في الإنتاج تلقائيًا. مرّر --confirm-production صراحة أو ارفع الصور من لوحة التحكم.');

            return self::FAILURE;
        }

        $path = $this->option('path') ?: config('store.initial_catalog_path');
        if (! $path || ! is_dir($path)) {
            $this->error('مجلد الصور غير موجود. حدّد --path أو STORE_INITIAL_CATALOG_PATH.');

            return self::FAILURE;
        }

        $manifestPath = $this->option('manifest') ?: database_path('seeders/data/initial-catalog.json');
        $manifest = json_decode((string) @file_get_contents($manifestPath), true);
        if (! is_array($manifest) || empty($manifest['products'])) {
            $this->error('ملف بيان الكتالوج الأولي غير صالح: '.$manifestPath);

            return self::FAILURE;
        }

        $created = 0;
        $skipped = 0;
        $published = 0;
        $publish = (bool) $this->option('publish');

        DB::transaction(function () use ($manifest, $path, $publish, &$created, &$skipped, &$published): void {
            $categories = [];
            foreach ($manifest['categories'] ?? [] as $categoryData) {
                $categories[$categoryData['slug']] = Category::query()->firstOrCreate(
                    ['slug' => $categoryData['slug']],
                    [
                        'name' => $categoryData['name'],
                        'description' => $categoryData['description'] ?? ($publish
                            ? null
                            : 'تصنيف من كتالوج المؤسسة — جاهز لمراجعة المالك وتفعيله.'),
                        'sort_order' => $categoryData['sort_order'] ?? 0,
                        'is_active' => $publish,
                    ],
                );

                if ($publish) {
                    $categoryChanges = [];
                    if (! $categories[$categoryData['slug']]->is_active) {
                        $categoryChanges['is_active'] = true;
                    }
                    // Exact import-generated internal wording only; an
                    // owner-edited category description is never overwritten.
                    if (($categoryData['description'] ?? null) !== null
                        && in_array($categories[$categoryData['slug']]->description, [
                            'تصنيف مقترح من صور المنتجات الأولية — يحتاج مراجعة المالك وتفعيله قبل النشر.',
                            'تصنيف من كتالوج المؤسسة — جاهز لمراجعة المالك وتفعيله.',
                        ], true)) {
                        $categoryChanges['description'] = $categoryData['description'];
                    }
                    if ($categoryChanges !== []) {
                        $categories[$categoryData['slug']]->update($categoryChanges);
                    }
                }
            }

            // Hierarchy (ADR-019): nest manifest subcategories under
            // their main category. Create-only — a parent the owner
            // already set in Filament is never changed, and slugs,
            // products and images are untouched.
            foreach ($manifest['categories'] ?? [] as $categoryData) {
                $parentSlug = $categoryData['parent'] ?? null;
                $category = $categories[$categoryData['slug']] ?? null;
                $parent = is_string($parentSlug) ? ($categories[$parentSlug] ?? null) : null;
                if ($category !== null && $parent !== null
                    && $category->parent_id === null
                    && $parent->parent_id === null
                    && ! $category->children()->exists()) {
                    $category->update(['parent_id' => $parent->id]);
                }
            }

            foreach ($manifest['products'] as $item) {
                $existing = Product::withTrashed()->where('sku', $item['key'])->first();
                if ($existing !== null) {
                    if ($publish && $existing->deleted_at === null) {
                        // Clean only import-generated labels the owner never
                        // edited (exact match), even on already-published
                        // products, so internal wording never stays public.
                        $changes = $this->cleanedDraftLabels($existing, $item);
                        if ($existing->status !== 'published') {
                            $changes['status'] = 'published';
                            $changes['published_at'] = $existing->published_at ?? now();
                            $published++;
                        }
                        if ($changes !== []) {
                            $existing->update($changes);
                        } else {
                            $skipped++;
                        }
                    } else {
                        $skipped++;
                    }

                    continue;
                }

                $source = $this->resolveSourceFile($path, (string) $item['file']);
                if ($source === null) {
                    $this->warn('صورة مفقودة، تم التخطي: '.$item['file']);
                    $skipped++;

                    continue;
                }

                $imagePath = $this->storeOptimizedImage($source, (string) $item['key']);
                if ($imagePath === null) {
                    $this->warn('تعذّرت معالجة الصورة، تم التخطي: '.$item['file']);
                    $skipped++;

                    continue;
                }

                $specifications = $item['specifications'] ?? null;
                if ($publish && is_array($specifications)) {
                    unset($specifications['حالة البيانات']);
                    $specifications = $specifications === [] ? null : $specifications;
                }

                $attributes = [
                    'category_id' => $categories[$item['category']]->id ?? null,
                    'name' => $publish ? $this->publishedName($item['name']) : $item['name'],
                    'slug' => $item['slug'],
                    // Public cards show only a real product description from
                    // the manifest; never internal review/inquiry wording.
                    'short_description' => $item['short_description'] ?? ($publish
                        ? null
                        : 'مسودة أولية من صورة منتج — السعر والمواصفات والكمية تحتاج اعتماد المالك قبل النشر.'),
                    'specifications' => $specifications,
                    'size_label' => $item['size_label'] ?? null,
                    'color_label' => $item['color_label'] ?? null,
                    'pack_quantity' => $item['pack_quantity'] ?? null,
                    'price_unit_label' => $item['price_unit_label'] ?? null,
                    'min_order_quantity' => $item['min_order_quantity'] ?? null,
                    'order_multiple' => $item['order_multiple'] ?? null,
                    // Photo import knows no balance: stock stays unknown
                    // (untracked) until the merchant records it, and the
                    // product can never be purchased before that.
                    'stock_tracked' => false,
                    'is_presentation' => false,
                    'unit_label' => $item['unit_label'] ?? ($publish ? 'حسب الاستفسار' : 'وحدة للمراجعة'),
                    'price' => null,
                    'currency' => 'SAR',
                    'price_type' => 'inquiry',
                    'image_path' => $imagePath,
                    'status' => $publish ? 'published' : 'draft',
                    'published_at' => $publish ? now() : null,
                ];

                Product::query()->create([...$attributes, 'sku' => $item['key'], 'stock_quantity' => 0]);
                $created++;
                if ($publish) {
                    $published++;
                }
            }
        });

        app(AuditLogger::class)->log('catalog.initial_import', null, null, [
            'created' => $created,
            'published' => $published,
            'skipped' => $skipped,
            'publish' => $publish,
        ]);

        if ($publish) {
            $this->info("اكتمل الاستيراد والنشر: {$created} منتج جديد، {$published} منشور بسعر استفسار، {$skipped} متخطاة. التصنيفات مفعّلة.");
        } else {
            $this->info("اكتمل الاستيراد: {$created} منتج جديد، {$skipped} متخطى. جميع المنتجات بحالة مراجعة (غير منشورة للعامة حتى اعتماد المالك).");
        }

        return self::SUCCESS;
    }

    private function resolveSourceFile(string $folder, string $filename): ?string
    {
        $base = rtrim($folder, '/\\').DIRECTORY_SEPARATOR;
        $candidates = array_unique([
            $filename,
            str_replace('_', ' ', $filename),
            str_replace(' ', '_', $filename),
        ]);

        foreach ($candidates as $candidate) {
            $full = $base.$candidate;
            if (is_file($full)) {
                return $full;
            }
        }

        return null;
    }

    private function publishedName(string $name): string
    {
        return trim(str_replace('(مسودة للمراجعة)', '', $name));
    }

    /**
     * Clean only import-generated draft labels the owner has not edited.
     * Any owner-edited name/description/unit/specification is preserved.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function cleanedDraftLabels(Product $product, array $item): array
    {
        $changes = [];

        if ($product->name === $item['name']) {
            $changes['name'] = $this->publishedName($item['name']);
        }

        // Replace only the exact import-generated internal texts with the
        // manifest's real product description; owner edits are preserved.
        if (in_array($product->short_description, [
            'مسودة أولية من صورة منتج — السعر والمواصفات والكمية تحتاج اعتماد المالك قبل النشر.',
            'منتج من كتالوج مؤسسة سعود الشمري للبلاستيك — السعر والكمية ووحدة البيع تُؤكد عند الاستفسار.',
        ], true)) {
            $changes['short_description'] = $item['short_description'] ?? null;
        }

        if (in_array($product->unit_label, ['وحدة للمراجعة', 'وحدة البيع للمراجعة'], true)) {
            $changes['unit_label'] = 'حسب الاستفسار';
        }

        $specifications = $product->specifications;
        if (is_array($specifications) && array_key_exists('حالة البيانات', $specifications)) {
            unset($specifications['حالة البيانات']);
            $changes['specifications'] = $specifications === [] ? null : $specifications;
        }

        return $changes;
    }

    /**
     * Store an untouched original on the private disk and a crisp square
     * web-optimized derivative on the public disk without upscaling.
     */
    private function storeOptimizedImage(string $source, string $key): ?string
    {
        $info = @getimagesize($source);
        if ($info === false) {
            return null;
        }

        $original = file_get_contents($source);
        if ($original === false) {
            return null;
        }

        $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION)) ?: 'jpg';
        Storage::disk('local')->put('import-originals/initial-catalog/'.$key.'.'.$extension, $original);

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            default => false,
        };

        if ($image === false) {
            return null;
        }

        [$width, $height] = [$info[0], $info[1]];
        $maxDimension = 1200;
        if (max($width, $height) > $maxDimension) {
            $scale = $maxDimension / max($width, $height);
            $resized = imagescale($image, (int) round($width * $scale), (int) round($height * $scale));
            if ($resized !== false) {
                imagedestroy($image);
                $image = $resized;
                [$width, $height] = [imagesx($image), imagesy($image)];
            }
        }

        // Pad non-square images cleanly onto a square #FFFFFF canvas so cards
        // stay aligned without cropping or upscaling low-res sources.
        $side = max($width, $height);
        $canvas = imagecreatetruecolor($side, $side);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        $dstX = (int) floor(($side - $width) / 2);
        $dstY = (int) floor(($side - $height) / 2);
        imagecopy($canvas, $image, $dstX, $dstY, 0, 0, $width, $height);
        imagedestroy($image);

        ob_start();
        imagejpeg($canvas, null, 88);
        $derivative = (string) ob_get_clean();
        imagedestroy($canvas);

        if ($info[2] === IMAGETYPE_JPEG && $width === $height && max($info[0], $info[1]) <= $maxDimension
            && strlen($derivative) > strlen($original)) {
            $derivative = $original;
        }

        $publicPath = 'products/initial/'.strtolower($key).'.jpg';
        Storage::disk('public')->put($publicPath, $derivative);

        return $publicPath;
    }
}
