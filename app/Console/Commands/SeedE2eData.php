<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Services\StoreSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Isolated browser-test (Playwright) fixture: one purchasable product with
 * complete PIM data (approved price/unit, tracked stock, minimum order
 * quantity and order multiple) plus sales settings with pickup, delivery
 * zone, cash on delivery, bank transfer and the development payment
 * method, so the full guest purchase journey can run end to end.
 *
 * Hard guards: never in production, and only against a database whose
 * name marks it as throwaway (contains "test" or "e2e"), so the fixture
 * can never land in a merchant database.
 */
class SeedE2eData extends Command
{
    protected $signature = 'shmri:e2e-seed';

    protected $description = 'Seed isolated Playwright purchase-journey data (test/e2e databases only)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to seed e2e data in production.');

            return self::FAILURE;
        }

        $database = (string) DB::connection()->getDatabaseName();
        if (! preg_match('/(test|e2e)/i', $database)) {
            $this->error("Refusing to seed e2e data into database [{$database}]: name must contain test/e2e.");

            return self::FAILURE;
        }

        $category = Category::query()->updateOrCreate(
            ['slug' => 'e2e-category'],
            ['name' => 'أكواب ورقية', 'sort_order' => 999, 'is_active' => true, 'is_presentation' => false],
        );

        // Merchant-shaped row inside the throwaway database only. It is
        // deliberately NOT flagged presentation: presentation copies are
        // purchasable only while presentation mode is active, which would
        // hide every merchant row and change the journey under test. The
        // database-name guard above is the isolation boundary.
        Product::query()->updateOrCreate(
            ['sku' => 'E2E-001'],
            [
                'category_id' => $category->id,
                'name' => 'أكواب ورقية 7 أونصات',
                'slug' => 'e2e-fixed-price',
                'short_description' => 'أكواب ورقية للمشروبات الساخنة.',
                'unit_label' => 'كرتون',
                'price_unit_label' => 'كرتون',
                'size_label' => '7 أونصات',
                'pack_quantity' => 1000,
                'price' => '25.00',
                'currency' => 'SAR',
                'price_type' => 'fixed',
                'stock_quantity' => 50,
                'reserved_quantity' => 0,
                'stock_tracked' => true,
                'min_order_quantity' => 2,
                'order_multiple' => 2,
                'low_stock_threshold' => 1,
                'status' => 'published',
                'published_at' => now(),
                'is_presentation' => false,
            ],
        );

        // ADR-020 fixture: one product sold by retail pack and wholesale
        // carton from one shared base stock (100 packs).
        $unitsProduct = Product::query()->updateOrCreate(
            ['sku' => 'E2E-002'],
            [
                'category_id' => $category->id,
                'name' => 'أكواب ورقية 9 أونصات',
                'slug' => 'e2e-sale-units',
                'short_description' => 'أكواب ورقية تباع بالربطة والكرتون.',
                'unit_label' => 'ربطة',
                'price' => '6.25',
                'currency' => 'SAR',
                'price_type' => 'fixed',
                'stock_quantity' => 100,
                'reserved_quantity' => 0,
                'stock_tracked' => true,
                'low_stock_threshold' => 1,
                'status' => 'published',
                'published_at' => now(),
                'is_presentation' => false,
            ],
        );
        ProductSaleUnit::query()->updateOrCreate(
            ['product_id' => $unitsProduct->id, 'name' => 'ربطة'],
            ['kind' => 'retail', 'price' => '6.25', 'conversion_factor' => 1,
                'contains_label' => '50 حبة', 'is_default' => true,
                'is_available' => true, 'pending_approval' => false, 'sort_order' => 1],
        );
        ProductSaleUnit::query()->updateOrCreate(
            ['product_id' => $unitsProduct->id, 'name' => 'كرتون'],
            ['kind' => 'wholesale', 'price' => '110.00', 'conversion_factor' => 20,
                'contains_label' => '20 ربطة', 'is_default' => false,
                'is_available' => true, 'pending_approval' => false, 'sort_order' => 2],
        );

        app(StoreSettings::class)->update([
            'mode' => 'sales',
            'sales_enabled' => true,
            'pickup_enabled' => true,
            'delivery_enabled' => true,
            'free_delivery_enabled' => true,
            'free_delivery_threshold' => '500.00',
            'cod_enabled' => true,
            'bank_transfer_enabled' => true,
            'bank_transfer_instructions' => 'حوّل المبلغ ثم أرسل إشعار التحويل لفريق المؤسسة.',
            'fake_payment_enabled' => false,
            'demo_commerce_enabled' => false,
        ]);

        DeliveryZone::query()->updateOrCreate(
            ['name' => 'داخل المدينة'],
            ['fee' => '15.00', 'delivery_time_text' => null,
                'free_delivery_included' => true, 'is_active' => true, 'sort_order' => 0],
        );

        $this->info('e2e purchase-journey data seeded into '.$database);

        return self::SUCCESS;
    }
}
