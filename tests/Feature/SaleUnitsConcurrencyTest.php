<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Services\StoreSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ADR-020 concurrency proof: two processes race for the same shared base
 * stock through DIFFERENT sale units (1 carton = 20 base vs 1 pack = 1
 * base, stock 20). Whichever wins, the other must be rejected and
 * reserved_quantity must never exceed stock. Committed data (no
 * RefreshDatabase) so subprocesses see it; cleaned up afterwards.
 */
it('concurrent wholesale vs retail checkouts cannot oversell shared stock', function (): void {
    Artisan::call('migrate', ['--force' => true]);

    $suffix = uniqid();
    $product = null;
    $script = tempnam(sys_get_temp_dir(), 'shmri-su-race-').'.php';
    $barrier = tempnam(sys_get_temp_dir(), 'shmri-su-barrier-');
    unlink($barrier);

    try {
        app(StoreSettings::class)->update([
            'mode' => 'sales', 'sales_enabled' => true,
            'pickup_enabled' => true, 'cod_enabled' => true,
        ]);
        $product = Product::factory()->create([
            'sku' => 'SU-RACE-'.$suffix,
            'slug' => 'su-race-'.$suffix,
            'price_type' => 'fixed', 'price' => '6.25', 'unit_label' => 'ربطة',
            'stock_quantity' => 20,
        ]);
        $retail = ProductSaleUnit::query()->create([
            'product_id' => $product->id, 'name' => 'ربطة', 'kind' => 'retail',
            'price' => '6.25', 'conversion_factor' => 1, 'is_default' => true,
        ]);
        $wholesale = ProductSaleUnit::query()->create([
            'product_id' => $product->id, 'name' => 'كرتون', 'kind' => 'wholesale',
            'price' => '110.00', 'conversion_factor' => 20,
        ]);

        file_put_contents($script, <<<'PHP'
<?php
[$_, $productId, $unitId, $barrier, $worker] = $argv;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$deadline = microtime(true) + 20;
while (! file_exists($barrier) && microtime(true) < $deadline) {
    usleep(2000);
}
$session = new Illuminate\Session\Store('su-race-'.$worker, new Illuminate\Session\ArraySessionHandler(120));
$session->start();
$session->setId('su-race-session-'.$worker);
$product = App\Models\Product::query()->findOrFail((int) $productId);
app(App\Services\CartService::class)->add($session, $product, 1, (int) $unitId);
try {
    $result = app(App\Services\CheckoutService::class)->placeOrder($session, [
        'guest_name' => 'متسابق',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], 'su-race-key-'.$worker);
    echo 'SUCCESS '.$result['order']->public_reference;
} catch (Throwable $e) {
    echo 'REJECTED '.get_class($e);
}
PHP);

        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'PHPRC' => getenv('PHPRC') ?: '',
        ]);

        $processes = [];
        foreach (['a' => $wholesale->id, 'b' => $retail->id] as $worker => $unitId) {
            $processes[$worker] = proc_open(
                [PHP_BINARY, $script, (string) $product->id, (string) $unitId, $barrier, $worker],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );
            $processes[$worker.'_pipes'] = $pipes;
        }
        file_put_contents($barrier, 'go');

        $outputs = [];
        foreach (['a', 'b'] as $worker) {
            $outputs[] = stream_get_contents($processes[$worker.'_pipes'][1]);
            fclose($processes[$worker.'_pipes'][1]);
            fclose($processes[$worker.'_pipes'][2]);
            proc_close($processes[$worker]);
        }

        $successes = array_filter($outputs, fn ($o) => str_starts_with((string) $o, 'SUCCESS'));
        $rejected = array_filter($outputs, fn ($o) => str_starts_with((string) $o, 'REJECTED'));
        $fresh = $product->fresh();

        expect(count($successes))->toBe(1, 'outputs: '.implode(' | ', $outputs))
            ->and(count($rejected))->toBe(1)
            ->and(Order::query()->whereHas('items', fn ($q) => $q->where('product_id', $product->id))->count())->toBe(1)
            ->and($fresh->reserved_quantity)->toBeLessThanOrEqual(20)
            ->and($fresh->stock_quantity)->toBe(20);
    } finally {
        if ($product !== null) {
            $orderIds = DB::table('order_items')->where('product_id', $product->id)->pluck('order_id');
            DB::table('stock_movements')->where('product_id', $product->id)->delete();
            DB::table('order_status_history')->whereIn('order_id', $orderIds)->delete();
            DB::table('payment_attempts')->whereIn('order_id', $orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
            DB::table('orders')->whereIn('id', $orderIds)->delete();
            DB::table('audit_logs')->where('auditable_type', Order::class)->whereIn('auditable_id', $orderIds)->delete();
            $categoryId = $product->category_id;
            $product->forceDelete();
            if ($categoryId) {
                DB::table('categories')->where('id', $categoryId)->delete();
            }
        }
        DB::table('audit_logs')->where('action', 'store_settings.updated')->whereNull('user_id')->delete();
        DB::table('store_settings')->whereIn('key', ['mode', 'sales_enabled', 'pickup_enabled', 'cod_enabled'])->delete();
        Cache::forget('store-settings.values');
        @unlink($script);
        @unlink($barrier);
    }
});
