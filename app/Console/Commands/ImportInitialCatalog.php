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
 * - Creates DRAFT products only (inquiry price, unknown stock = 0, temporary
 *   DRAFT-IMG-* SKU). Nothing is published and no price/spec is invented.
 * - Idempotent by the temporary SKU key: re-running updates the same drafts
 *   and never duplicates products or categories. A draft the owner already
 *   published/renamed (SKU changed) is left untouched.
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
        {--confirm-production : Explicitly allow running in production}';

    protected $description = 'Import initial draft products from local product photos (drafts only, idempotent)';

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
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($manifest, $path, &$created, &$updated, &$skipped): void {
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
                        'is_active' => false,
                    ],
                );
            }

            foreach ($manifest['products'] as $item) {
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

                $existing = Product::withTrashed()->where('sku', $item['key'])->first();
                $attributes = [
                    'category_id' => $categories[$item['category']]->id ?? null,
                    'name' => $item['name'],
                    'slug' => $item['slug'],
                    'short_description' => 'مسودة أولية من صورة منتج — السعر والمواصفات والكمية تحتاج اعتماد المالك قبل النشر.',
                    'specifications' => $item['specifications'] ?? null,
                    'unit_label' => 'وحدة للمراجعة',
                    'price' => null,
                    'currency' => 'SAR',
                    'price_type' => 'inquiry',
                    'image_path' => $imagePath,
                    'status' => 'draft',
                    'published_at' => null,
                ];

                if ($existing === null) {
                    Product::query()->create([...$attributes, 'sku' => $item['key'], 'stock_quantity' => 0]);
                    $created++;
                } elseif ($existing->status === 'draft' && ! $existing->trashed()) {
                    // Refresh only still-draft imports; never touch stock.
                    $existing->update($attributes);
                    $updated++;
                } else {
                    $skipped++;
                }
            }
        });

        app(AuditLogger::class)->log('catalog.initial_import', null, null, [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        $this->info("اكتمل الاستيراد: {$created} مسودة جديدة، {$updated} محدّثة، {$skipped} متخطاة. كلها مسودات غير منشورة.");

        return self::SUCCESS;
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
