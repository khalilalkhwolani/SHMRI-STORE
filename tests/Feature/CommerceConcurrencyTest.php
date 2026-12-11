<?php

use App\Models\Order;
use App\Models\Product;
use App\Services\StoreSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Real concurrency proof: two independent PHP processes race to buy the
 * last unit. Exactly one order may be created and reserved_quantity must
 * never exceed stock (no overselling). Data is committed (no
 * RefreshDatabase) so subprocesses see it, and cleaned up afterwards.
 */
it('two concurrent checkouts cannot oversell the last unit', function (): void {
    Artisan::call('migrate', ['--force' => true]);

    $suffix = uniqid();
    $product = null;
    $script = tempnam(sys_get_temp_dir(), 'shmri-race-').'.php';
    $barrier = tempnam(sys_get_temp_dir(), 'shmri-barrier-');
    unlink($barrier);

    try {
        app(StoreSettings::class)->update([
            'mode' => 'sales', 'sales_enabled' => true,
            'pickup_enabled' => true, 'cod_enabled' => true,
        ]);
        $product = Product::factory()->create([
            'sku' => 'RACE-'.$suffix,
            'slug' => 'race-'.$suffix,
            'price_type' => 'fixed',
            'price' => '50.00',
            'stock_quantity' => 1,
        ]);

        file_put_contents($script, <<<'PHP'
<?php
[$_, $productId, $barrier, $worker] = $argv;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Start barrier: both workers proceed together.
$deadline = microtime(true) + 20;
while (! file_exists($barrier) && microtime(true) < $deadline) {
    usleep(2000);
}
$session = new Illuminate\Session\Store('race-'.$worker, new Illuminate\Session\ArraySessionHandler(120));
$session->start();
$session->setId('race-session-'.$worker);
$product = App\Models\Product::query()->findOrFail((int) $productId);
app(App\Services\CartService::class)->add($session, $product, 1);
try {
    $result = app(App\Services\CheckoutService::class)->placeOrder($session, [
        'guest_name' => 'متسابق تجريبي',
        'guest_phone' => '0501234567',
        'fulfillment_method' => 'pickup',
        'payment_method' => 'cash_on_delivery',
        'policy_accepted' => true,
    ], 'race-key-'.$worker);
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
        foreach (['a', 'b'] as $worker) {
            $processes[$worker] = proc_open(
                [PHP_BINARY, $script, (string) $product->id, $barrier, $worker],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );
            $processes[$worker.'_pipes'] = $pipes;
        }
        // Release both workers at once.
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

        expect(count($successes))->toBe(1, 'outputs: '.implode(' | ', $outputs))
            ->and(count($rejected))->toBe(1)
            ->and(Order::query()->whereHas('items', fn ($q) => $q->where('product_id', $product->id))->count())->toBe(1)
            ->and($product->fresh()->reserved_quantity)->toBe(1)
            ->and($product->fresh()->stock_quantity)->toBe(1);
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
        // Remove committed settings so other tests see config defaults.
        DB::table('audit_logs')->where('action', 'store_settings.updated')->whereNull('user_id')->delete();
        DB::table('store_settings')->whereIn('key', ['mode', 'sales_enabled', 'pickup_enabled', 'cod_enabled'])->delete();
        Cache::forget('store-settings.values');
        @unlink($script);
        @unlink($barrier);
    }
});
