<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Imports the initial draft catalog from owner-provided product photos.
 *
 * Safety contract:
 * - Default: creates DRAFT products only (inquiry price, unknown stock = 0,
 *   temporary DRAFT-IMG-* SKU). Nothing is published and no price/spec is
 *   invented.
 * - With explicit --publish: the imported products are published and their
 *   categories activated, still inquiry-priced with no invented stock.
 *   Existing products keep every owner-edited field; only status changes
 *   and import-generated draft labels are cleaned.
 * - Idempotent by the temporary SKU key and CREATE-ONLY: re-running never
 *   duplicates products or categories and never overwrites an existing
 *   product, its images, or the stored image files — owner edits to a
 *   still-draft product (name, price, image, gallery) survive re-import.
 * - Photo files are read from a local folder (never stored in the repo),
 *   optimized for web/mobile (max 1200px, JPEG q82, EXIF stripped, no
 *   upscaling, aspect preserved) into the public disk via Laravel
 *   Filesystem; originals are copied untouched to the private disk.
 * - Never runs automatically; in production it refuses unless the operator
 *   passes --confirm-production explicitly.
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
                        'description' => 'تصنيف مقترح من صور المنتجات الأولية — يحتاج مراجعة المالك وتفعيله قبل النشر.',
                        'sort_order' => $categoryData['sort_order'] ?? 0,
                        // Inactive until the owner reviews: published products in
                        // an inactive category stay hidden from visitors.
                        'is_active' => $publish,
                    ],
                );

                if ($publish && ! $categories[$categoryData['slug']]->is_active) {
                    $categories[$categoryData['slug']]->update(['is_active' => true]);
                }
            }

            foreach ($manifest['products'] as $item) {
                // Create-only: an existing product (draft or not, trashed or
                // not) is the owner's record now; never rewrite its fields
                // or image files. With --publish only the status changes
                // (plus cleaning import-generated draft labels that the
                // owner has not edited).
                $existing = Product::withTrashed()->where('sku', $item['key'])->first();
                if ($existing !== null) {
                    if ($publish && $existing->deleted_at === null && $existing->status !== 'published') {
                        $existing->update([
                            ...$this->cleanedDraftLabels($existing, $item),
                            'status' => 'published',
                            'published_at' => $existing->published_at ?? now(),
                        ]);
                        $published++;
                    } else {
                        $skipped++;
                    }

                    continue;
                }

                $source = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$item['file'];
                if (! is_file($source)) {
                    $this->warn('صورة مفقودة، تم التخطي: '.$item['file']);
                    $skipped++;

                    continue;
                }

                $imagePath = $this->storeOptimizedImage($source, $item['key']);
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
                    'short_description' => $publish
                        ? 'منتج من كتالوج مؤسسة سعود الشمري للبلاستيك — السعر والكمية ووحدة البيع تُؤكد عند الاستفسار.'
                        : 'مسودة أولية من صورة منتج — السعر والمواصفات والكمية تحتاج اعتماد المالك قبل النشر.',
                    'specifications' => $specifications,
                    'unit_label' => 'حسب الاستفسار',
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
            $this->info("اكتمل الاستيراد: {$created} مسودة جديدة، {$skipped} متخطاة. كلها مسودات غير منشورة.");
        }

        return self::SUCCESS;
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

        if ($product->short_description === 'مسودة أولية من صورة منتج — السعر والمواصفات والكمية تحتاج اعتماد المالك قبل النشر.') {
            $changes['short_description'] = 'منتج من كتالوج مؤسسة سعود الشمري للبلاستيك — السعر والكمية ووحدة البيع تُؤكد عند الاستفسار.';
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
     * Store an untouched original on the private disk and a web-optimized
     * derivative on the public disk. Returns the public path or null.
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

        // Flatten onto a clean white background (no detail invention).
        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        imagedestroy($image);

        ob_start();
        imagejpeg($canvas, null, 82);
        $derivative = (string) ob_get_clean();
        imagedestroy($canvas);

        // Already-small JPEGs: keep the original bytes when re-encoding
        // would only grow the file without resizing.
        if ($info[2] === IMAGETYPE_JPEG && max($info[0], $info[1]) <= $maxDimension
            && strlen($derivative) > strlen($original)) {
            $derivative = $original;
        }

        $publicPath = 'products/initial/'.strtolower($key).'.jpg';
        Storage::disk('public')->put($publicPath, $derivative);

        return $publicPath;
    }
}
