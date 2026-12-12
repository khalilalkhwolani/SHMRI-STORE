<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\StoreSettings;
use Illuminate\Console\Command;

/**
 * Store presentation mode: one command prepares the complete store
 * for showing to the establishment owner — sales mode, prices and
 * stock on published products, pickup, cash on delivery and bank
 * transfer. Prices stay editable from the admin panel and are not
 * recorded anywhere as merchant-approved prices. Blocked in
 * production; `--off` returns to inquiry mode without deleting
 * orders or data.
 */
class DemoCommerce extends Command
{
    protected $signature = 'shmri:presentation {--off : إيقاف وضع العرض والعودة لوضع الاستفسار}';

    protected $aliases = ['shmri:demo-commerce'];

    protected $description = 'تجهيز المتجر كاملًا للعرض: بيع وأسعار ومخزون ودفع عند الاستلام وتحويل بنكي';

    private const DEMO_STOCK_TARGET = 50;

    public function handle(StoreSettings $settings, InventoryService $inventory): int
    {
        if (app()->environment('production')) {
            $this->error('وضع العرض محجوب في الإنتاج؛ فعّله على بيئة العرض المحلية.');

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
                    // Presentation amounts, editable from the admin panel.
                    'price' => number_format(25 + ($product->id % 8) * 5, 2, '.', ''),
                    'specifications' => $specs,
                ]);
                $priced++;
            }

            if ($product->availableQuantity() < self::DEMO_STOCK_TARGET) {
                $inventory->adjust(
                    $product,
                    self::DEMO_STOCK_TARGET - $product->availableQuantity(),
                    null,
                    'تهيئة مخزون العرض',
                    'demo-commerce',
                );
                $stocked++;
            }
        });

        $settings->update([
            'mode' => 'sales',
            'sales_enabled' => true,
            'fake_payment_enabled' => false,
            'pickup_enabled' => true,
            'cod_enabled' => true,
            'bank_transfer_enabled' => true,
            'bank_transfer_instructions' => $settings->get('bank_transfer_instructions')
                ?: 'بعد تأكيد الطلب سيتواصل معك فريق المؤسسة لتزويدك ببيانات التحويل وإتمام عملية الشراء.',
            'demo_commerce_enabled' => true,
        ]);

        app(AuditLogger::class)->log('store.presentation_enabled', null, null, [
            'demo_priced_products' => $priced,
            'demo_stocked_products' => $stocked,
        ]);

        $this->info('المتجر جاهز للعرض: سلة وشراء ودفع عند الاستلام وتحويل بنكي وتتبع طلبات.');
        $this->line('الأسعار والمخزون قابلة للتعديل من لوحة الإدارة في أي وقت.');
        $this->line('للإيقاف والعودة لوضع الاستفسار: php artisan shmri:presentation --off');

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
            'cod_enabled' => false,
            'bank_transfer_enabled' => false,
            'demo_commerce_enabled' => false,
        ]);

        app(AuditLogger::class)->log('store.presentation_disabled', null, null, [
            'reverted_demo_prices' => $reverted,
        ]);

        $this->info('أُوقف وضع العرض: عاد المتجر لوضع الكتالوج والاستفسار. الطلبات والبيانات محفوظة كما هي.');

        return self::SUCCESS;
    }
}
