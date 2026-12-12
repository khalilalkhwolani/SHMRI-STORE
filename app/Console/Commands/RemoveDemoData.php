<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Models\StorePage;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes presentation/demo records (`is_presentation=true`, plus legacy
 * labelled records from before the flag existed) so the catalog holds
 * only merchant data. Merchant products, orders and inquiries are never
 * touched; flagged presentation orders/inquiries stay for history and
 * are excluded from merchant statistics. Order items keep snapshots.
 */
class RemoveDemoData extends Command
{
    protected $signature = 'shmri:remove-demo-data';

    protected $description = 'Remove presentation/demo products, category, banner and page from the catalog';

    public function handle(): int
    {
        $counts = DB::transaction(function (): array {
            $products = Product::withTrashed()
                ->where(fn ($query) => $query->where('is_presentation', true)
                    ->orWhere('sku', 'like', 'DEMO-%'))
                ->get();
            foreach ($products as $product) {
                $product->images()->delete();
                $product->stockMovements()->delete();
                // Merchant inquiries on a presentation copy are flagged
                // presentation themselves; remove them with the copy.
                // order_items.product_id is nullOnDelete and order items
                // keep their own snapshots, so history stays intact.
                $product->inquiries()->where('is_presentation', true)->delete();
                $product->inquiries()->update(['product_id' => null]);
                $product->forceDelete();
            }

            $categories = Category::withTrashed()
                ->where(fn ($query) => $query->where('is_presentation', true)
                    ->orWhere('slug', 'demo-category'))
                ->get();
            foreach ($categories as $category) {
                // Merchant products are never deleted with a category;
                // the FK nulls their category instead.
                $category->forceDelete();
            }

            $banners = Banner::query()
                ->where(fn ($query) => $query->where('is_presentation', true)
                    ->orWhere('title', 'بنر تجريبي'))
                ->delete();
            $pages = StorePage::query()
                ->where(fn ($query) => $query->where('is_presentation', true)
                    ->orWhere('slug', 'demo-page'))
                ->delete();

            return [
                'products' => $products->count(),
                'categories' => $categories->count(),
                'banners' => $banners,
                'pages' => $pages,
            ];
        });

        app(AuditLogger::class)->log('catalog.demo_removed', null, null, $counts);

        $this->info("أُزيلت بيانات العرض: {$counts['products']} منتج، {$counts['categories']} تصنيف، {$counts['banners']} بنر، {$counts['pages']} صفحة.");

        return self::SUCCESS;
    }
}
