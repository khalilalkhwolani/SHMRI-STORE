<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Database upgrade path: a pre-commerce schema (migrations up to
 * 2026_12_11_000009, matching the catalog+inquiry baseline) holding
 * representative merchant data must upgrade to the current schema with
 * every row, value and relation preserved. Runs against its own
 * throwaway PostgreSQL database, never the shared test database.
 */
it('upgrades a pre-commerce database to the current schema without data loss', function (): void {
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
        config('database.connections.pgsql'),
        ['database' => $database],
    )]);
    DB::purge('upgrade_test');

    try {
        $preCommerce = collect(glob(database_path('migrations/2026_12_11_*.php')))
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->values()
            ->all();
        expect($preCommerce)->toHaveCount(9);

        expect(Artisan::call('migrate', [
            '--database' => 'upgrade_test',
            '--path' => $preCommerce,
            '--force' => true,
        ]))->toBe(0);

        $db = DB::connection('upgrade_test');
        $now = now();

        $db->table('users')->insert([
            'name' => 'مالك اختبار الترقية', 'email' => 'upgrade-owner@example.test',
            'password' => 'x', 'role' => 'owner', 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('categories')->insert([
            'name' => 'تصنيف ترقية', 'slug' => 'upgrade-cat', 'description' => 'وصف',
            'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('products')->insert([
            [
                'category_id' => 1, 'name' => 'منتج ترقية', 'slug' => 'upgrade-product',
                'sku' => 'UPG-001', 'unit_label' => 'كرتون', 'price' => '123.45',
                'currency' => 'SAR', 'price_type' => 'fixed', 'stock_quantity' => 37,
                'low_stock_threshold' => 5, 'status' => 'published', 'published_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'category_id' => 1, 'name' => 'منتج استفسار ترقية', 'slug' => 'upgrade-inquiry-product',
                'sku' => 'UPG-002', 'unit_label' => 'ربطة', 'price' => null,
                'currency' => 'SAR', 'price_type' => 'inquiry', 'stock_quantity' => 0,
                'low_stock_threshold' => 5, 'status' => 'draft', 'published_at' => null,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);
        $db->table('inquiries')->insert([
            'product_id' => 1, 'name' => 'عميل ترقية', 'phone' => '0501234567',
            'quantity' => 4, 'message' => 'استفسار قبل الترقية', 'status' => 'new',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('stock_movements')->insert([
            'product_id' => 1, 'user_id' => 1, 'type' => 'in', 'quantity_delta' => 37,
            'reference' => 'UPG-OPEN', 'note' => 'رصيد افتتاحي قبل الترقية',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('store_pages')->insert([
            'title' => 'صفحة ترقية', 'slug' => 'upgrade-page', 'body' => 'محتوى قبل الترقية',
            'is_published' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('banners')->insert([
            'title' => 'بنر ترقية', 'subtitle' => 'قبل', 'is_active' => true,
            'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $before = collect(['users', 'categories', 'products', 'inquiries', 'stock_movements', 'store_pages', 'banners'])
            ->mapWithKeys(fn (string $table): array => [$table => $db->table($table)->count()]);
        expect($before->all())->toBe([
            'users' => 1, 'categories' => 1, 'products' => 2, 'inquiries' => 1,
            'stock_movements' => 1, 'store_pages' => 1, 'banners' => 1,
        ]);
        expect($db->table('migrations')->count())->toBe(9);

        // Apply every remaining (commerce-era) migration on top.
        expect(Artisan::call('migrate', [
            '--database' => 'upgrade_test',
            '--force' => true,
        ]))->toBe(0);

        foreach ($before as $table => $count) {
            expect($db->table($table)->count())->toBe($count, "row count changed for {$table}");
        }
        expect($db->table('migrations')->count())->toBeGreaterThan(9);

        $product = $db->table('products')->where('sku', 'UPG-001')->first();
        expect($product->category_id)->toBe(1)
            ->and((string) $product->price)->toBe('123.45')
            ->and($product->stock_quantity)->toBe(37)
            ->and($product->reserved_quantity)->toBe(0)
            ->and($product->status)->toBe('published');

        $inquiryProduct = $db->table('products')->where('sku', 'UPG-002')->first();
        expect($inquiryProduct->price)->toBeNull()
            ->and($inquiryProduct->status)->toBe('draft');

        $movement = $db->table('stock_movements')->first();
        expect($movement->product_id)->toBe(1)
            ->and($movement->user_id)->toBe(1)
            ->and($movement->quantity_delta)->toBe(37)
            ->and($movement->reserved_delta)->toBe(0)
            ->and($movement->order_id)->toBeNull();

        expect($db->table('users')->value('email'))->toBe('upgrade-owner@example.test')
            ->and($db->table('categories')->value('slug'))->toBe('upgrade-cat')
            ->and($db->table('inquiries')->value('phone'))->toBe('0501234567')
            ->and($db->table('store_pages')->value('slug'))->toBe('upgrade-page')
            ->and($db->table('banners')->value('title'))->toBe('بنر ترقية');

        foreach (['product_images', 'store_settings', 'audit_logs', 'orders', 'order_items', 'payment_attempts', 'order_status_history'] as $table) {
            expect($db->table($table)->count())->toBe(0, "new table {$table} should start empty");
        }
    } finally {
        DB::purge('upgrade_test');
        DB::statement('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
    }
});
