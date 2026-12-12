<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stage 5/6 migration path on a throwaway database (no RefreshDatabase:
 * CREATE DATABASE cannot run inside its transaction). A pre-000017 schema
 * holding legacy JSON shipping zones and paid orders must upgrade with
 * zones preserved as records and the payment ledger backfilled.
 */
it('migration 000017 moves JSON zones to records and backfills the payment ledger', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Upgrade path is verified on PostgreSQL only.');
    }
    $database = 'shmri_upgrade_'.Str::lower(Str::random(10));
    try {
        DB::statement('CREATE DATABASE "'.$database.'"');
    } catch (QueryException) {
        $this->markTestSkipped('Test database user cannot create a throwaway database.');
    }
    config(['database.connections.upgrade_test' => array_merge(
        config('database.connections.pgsql'), ['database' => $database],
    )]);
    DB::purge('upgrade_test');

    try {
        $before = collect(glob(database_path('migrations/*.php')))
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->reject(fn (string $path): bool => str_contains($path, '000017') || str_contains($path, '000018'))
            ->values()->all();
        expect(Artisan::call('migrate', [
            '--database' => 'upgrade_test', '--path' => $before, '--force' => true,
        ]))->toBe(0);

        $db = DB::connection('upgrade_test');
        $now = now();
        $db->table('store_settings')->insert([
            'key' => 'shipping_zones',
            'value' => json_encode([
                ['name' => 'داخل المدينة', 'fee' => '15.00'],
                ['name' => 'خارج المدينة', 'fee' => '35.50'],
                ['name' => 'قيمة فاسدة', 'fee' => 'abc'],
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $orderId = $db->table('orders')->insertGetId([
            'public_reference' => 'SHM-UPGRADE1', 'guest_name' => 'عميل', 'guest_phone' => '0501234567',
            'fulfillment_method' => 'pickup', 'status' => 'confirmed', 'payment_status' => 'paid',
            'fulfillment_status' => 'unfulfilled', 'return_status' => 'none',
            'reservation_status' => 'active', 'payment_method' => 'fake', 'currency' => 'SAR',
            'subtotal' => '100.00', 'shipping_fee' => '0.00', 'tax_amount' => '0.00', 'total' => '100.00',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('payment_attempts')->insert([
            'order_id' => $orderId, 'provider' => 'fake', 'method' => 'fake', 'status' => 'succeeded',
            'amount' => '100.00', 'currency' => 'SAR', 'provider_reference' => 'fake-upg-1',
            'processed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $legacyId = $db->table('orders')->insertGetId([
            'public_reference' => 'SHM-UPGRADE2', 'guest_name' => 'عميل', 'guest_phone' => '0501234567',
            'fulfillment_method' => 'pickup', 'status' => 'confirmed', 'payment_status' => 'paid',
            'fulfillment_status' => 'unfulfilled', 'return_status' => 'none',
            'reservation_status' => 'active', 'payment_method' => 'cash_on_delivery', 'currency' => 'SAR',
            'subtotal' => '80.00', 'shipping_fee' => '0.00', 'tax_amount' => '0.00', 'total' => '80.00',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        expect(Artisan::call('migrate', [
            '--database' => 'upgrade_test',
            '--path' => ['database/migrations/2026_12_12_000017_delivery_zones_and_payment_ledger.php'],
            '--force' => true,
        ]))->toBe(0);

        $zones = $db->table('delivery_zones')->orderBy('sort_order')->get();
        expect($zones)->toHaveCount(2)
            ->and($zones[0]->name)->toBe('داخل المدينة')
            ->and((string) $zones[0]->fee)->toBe('15.00')
            ->and((bool) $zones[0]->is_active)->toBeTrue()
            ->and((bool) $zones[0]->free_delivery_included)->toBeFalse()
            ->and((string) $zones[1]->fee)->toBe('35.50');

        $records = $db->table('order_payment_records')->orderBy('id')->get();
        expect($records)->toHaveCount(2)
            ->and($records[0]->order_id)->toBe($orderId)
            ->and((string) $records[0]->amount)->toBe('100.00')
            ->and($records[0]->payment_attempt_id)->not->toBeNull()
            ->and($records[1]->order_id)->toBe($legacyId)
            ->and((string) $records[1]->amount)->toBe('80.00');
    } finally {
        DB::disconnect('upgrade_test');
        DB::statement('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
    }
});
