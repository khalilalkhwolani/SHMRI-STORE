<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\StoreSettings;
use Illuminate\Console\Command;

/**
 * Owner demo-commerce preview (local/testing ONLY, hard-blocked in
 * production): one command makes the full purchase path visible —
 * sales mode, clearly-labelled demo prices/stock on published inquiry
 * products, pickup, and the fake payment method labelled
 * «دفع تجريبي (معاينة)». Demo prices are NEVER merchant prices; the
 * storefront shows a demo banner and per-price label while active.
 * `--off` returns to inquiry mode without deleting orders or data.
 */
class DemoCommerce extends Command
{
    protected $signature = 'shmri:demo-commerce {--off : إيقاف وضع التجربة والعودة لوضع الاستفسار}';

    protected $description = 'تفعيل/إيقاف تجربة شراء كاملة للمالك محليًا (أسعار ومخزون ودفع تجريبية موسومة، محجوب في الإنتاج)';

    private const DEMO_STOCK_TARGET = 50;

    public function handle(StoreSettings $settings, InventoryService $inventory): int
    {
        if (app()->environment('production')) {
            $this->error('وضع تجربة الشراء محجوب في الإنتاج دائمًا؛ هو لمعاينة المالك محليًا فقط.');

            return self::FAILURE;
        }

        return $this->option('off')
            ? $this->disable($settings)
            : $this->enable($settings, $inventory);
    }

    private function enable(StoreSettings $settings, InventoryService $inventory): int
    {
        $priced = 0;
        $stocked = 0;

        Product::query()->published()->orderBy('id')->each(function (Product $product) use ($inventory, &$priced, &$stocked): void {
            if ($product->price_type !== 'fixed' || $product->price === null) {
                $specs = is_array($product->specifications) ? $product->specifications : [];
                $specs['demo_price'] = true;
                $product->update([
                    'price_type' => 'fixed',
                    // Deterministic, clearly demo amounts — never merchant prices.
                    'price' => number_format(25 + ($product->id % 8) * 5, 2, '.', ''),
                    'specifications' => $specs,
                ]);
                $priced++;
            }

            if ($product->availableQuantity() < self::DEMO_STOCK_TARGET) {
                $inventory->adjust(
                    $product,
                    self::DEMO_STOCK_TARGET - $product->stock_quantity,
                    null,
                    'مخزون تجريبي لوضع تجربة الشراء (معاينة المالك)',
                    'demo-commerce',
                );
                $stocked++;
            }
        });

        $settings->update([
            'mode' => 'sales',
            'sales_enabled' => true,
            'fake_payment_enabled' => true,
            'pickup_enabled' => true,
            'demo_commerce_enabled' => true,
        ]);

        app(AuditLogger::class)->log('store.demo_commerce_enabled', null, null, [
            'demo_priced_products' => $priced,
            'demo_stocked_products' => $stocked,
        ]);

        $this->info('وضع تجربة الشراء مفعّل محليًا: سلة وشراء ودفع تجريبي (معاينة) وتتبع طلبات ظاهرة الآن.');
        $this->warn('الأسعار والمخزون تجريبية موسومة للمعاينة فقط — ليست أسعار المؤسسة، ولا يُحصَّل أي مبلغ حقيقي.');
        $this->line('للإيقاف والعودة لوضع الاستفسار: php artisan shmri:demo-commerce --off');

        return self::SUCCESS;
    }

    private function disable(StoreSettings $settings): int
    {
        $reverted = 0;

        Product::query()->orderBy('id')->each(function (Product $product) use (&$reverted): void {
            $specs = is_array($product->specifications) ? $product->specifications : [];
            if (($specs['demo_price'] ?? false) === true) {
                unset($specs['demo_price']);
                $product->update([
                    'price_type' => 'inquiry',
                    'price' => null,
                    'specifications' => $specs,
                ]);
                $reverted++;
            }
        });

        $settings->update([
            'mode' => 'inquiry',
            'sales_enabled' => false,
            'fake_payment_enabled' => false,
            'demo_commerce_enabled' => false,
        ]);

        app(AuditLogger::class)->log('store.demo_commerce_disabled', null, null, [
            'reverted_demo_prices' => $reverted,
        ]);

        $this->info('أُوقف وضع التجربة: عاد المتجر لوضع الكتالوج والاستفسار. الطلبات والبيانات محفوظة كما هي.');

        return self::SUCCESS;
    }
}
