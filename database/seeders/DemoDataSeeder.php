<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Models\StorePage;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Clearly labelled demo data, seeded ONLY on explicit request
 * (php artisan db:seed --class=DemoDataSeeder) in local/testing.
 * DatabaseSeeder never calls this seeder.
 * Hard-blocked in production; every record carries a «تجريبي» label, demo
 * SKUs and `is_presentation=true`, so storefront scopes hide it in every
 * mode (including presentation, which shows only copies of merchant
 * products) and catalog export/import can never carry it to production.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo data seeding is explicit local/testing only and is blocked elsewhere.');
        }

        $category = Category::query()->updateOrCreate(
            ['slug' => 'demo-category'],
            [
                'name' => 'تصنيف تجريبي',
                'description' => 'بيانات تجريبية للعرض والتطوير فقط — ليست بيانات مؤسسة.',
                'sort_order' => 999,
                'is_active' => true,
                'is_presentation' => true,
            ],
        );

        Product::query()->updateOrCreate(
            ['sku' => 'DEMO-001'],
            [
                'category_id' => $category->id,
                'name' => 'منتج تجريبي بسعر معتمد (تجريبي)',
                'slug' => 'demo-product-fixed',
                'short_description' => 'منتج تجريبي للعرض فقط، السعر غير حقيقي.',
                'description' => 'بيانات تجريبية معزولة لبيئة التطوير والاختبار.',
                'specifications' => ['الحالة' => 'تجريبي'],
                'unit_label' => 'كرتون (تجريبي)',
                'price' => '10.00',
                'currency' => 'SAR',
                'price_type' => 'fixed',
                'stock_quantity' => 0,
                'low_stock_threshold' => 5,
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now(),
                'is_presentation' => true,
            ],
        );

        Product::query()->updateOrCreate(
            ['sku' => 'DEMO-002'],
            [
                'category_id' => $category->id,
                'name' => 'منتج تجريبي بسعر استفسار (تجريبي)',
                'slug' => 'demo-product-inquiry',
                'short_description' => 'منتج تجريبي للعرض فقط دون سعر.',
                'description' => 'بيانات تجريبية معزولة لبيئة التطوير والاختبار.',
                'specifications' => ['الحالة' => 'تجريبي'],
                'unit_label' => 'ربطة (تجريبي)',
                'price' => null,
                'currency' => 'SAR',
                'price_type' => 'inquiry',
                'stock_quantity' => 0,
                'low_stock_threshold' => 5,
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now(),
                'is_presentation' => true,
            ],
        );

        Banner::query()->updateOrCreate(
            ['title' => 'بنر تجريبي'],
            [
                'subtitle' => 'بيانات تجريبية للعرض فقط',
                'is_active' => false,
                'sort_order' => 999,
                'is_presentation' => true,
            ],
        );

        StorePage::query()->updateOrCreate(
            ['slug' => 'demo-page'],
            [
                'title' => 'صفحة تجريبية',
                'body' => 'محتوى تجريبي للعرض والتطوير فقط.',
                'is_published' => false,
                'is_presentation' => true,
            ],
        );
    }
}
