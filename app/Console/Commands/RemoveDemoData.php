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
 * Removes labelled demo records (DEMO-* products, demo-category, demo
 * banner/page) that an earlier explicit demo seed may have left behind,
 * so the storefront shows only real merchant catalog data.
 */
class RemoveDemoData extends Command
{
    protected $signature = 'shmri:remove-demo-data';

    protected $description = 'Remove labelled demo products/category/banner/page from the catalog';

    public function handle(): int
    {
        $counts = DB::transaction(function (): array {
            $products = Product::withTrashed()->where('sku', 'like', 'DEMO-%')->get();
            foreach ($products as $product) {
                $product->images()->delete();
                $product->stockMovements()->delete();
                $product->inquiries()->delete();
                // order_items.product_id is nullOnDelete and order items
                // keep their own snapshots, so history stays intact.
                $product->forceDelete();
            }

            $categories = Category::withTrashed()->where('slug', 'demo-category')->get();
            foreach ($categories as $category) {
                $category->forceDelete();
            }

            $banners = Banner::query()->where('title', 'بنر تجريبي')->delete();
            $pages = StorePage::query()->where('slug', 'demo-page')->delete();

            return [
                'products' => $products->count(),
                'categories' => $categories->count(),
                'banners' => $banners,
                'pages' => $pages,
            ];
        });

        app(AuditLogger::class)->log('catalog.demo_removed', null, null, $counts);

        $this->info("أُزيلت البيانات التجريبية: {$counts['products']} منتج، {$counts['categories']} تصنيف، {$counts['banners']} بنر، {$counts['pages']} صفحة.");

        return self::SUCCESS;
    }
}
