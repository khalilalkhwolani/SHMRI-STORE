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

/**
 * Sale-units upgrade path (ADR-020): a database at the pre-sale-units
 * schema (migrations up to 2026_12_13_000019) already holding products,
 * orders, order items, stock balances and movements must upgrade through
 * 000020 with every row, balance and relation preserved, legacy order
 * items backfilled as one sale unit = one base unit, and the new
 * product_sale_units table starting empty. Throwaway PostgreSQL database,
 * never the shared test database.
 */
it('upgrades a populated pre-sale-units database through the sale-units migration without data loss', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Upgrade path is verified on PostgreSQL only.');
    }

    $database = 'shmri_upgrade_units_'.Str::lower(Str::random(8));

    try {
        DB::statement('CREATE DATABASE "'.$database.'"');
    } catch (QueryException) {
        $this->markTestSkipped('Test database user cannot create a throwaway database.');
    }

    config(['database.connections.upgrade_units_test' => array_merge(
        config('database.connections.pgsql'),
        ['database' => $database],
    )]);
    DB::purge('upgrade_units_test');

    try {
        $preSaleUnits = collect(glob(database_path('migrations/*.php')))
            ->map(fn (string $path): string => basename($path))
            ->filter(fn (string $name): bool => $name < '2026_12_13_000020')
            ->map(fn (string $name): string => 'database/migrations/'.$name)
            ->values()
            ->all();
        expect($preSaleUnits)->not->toBeEmpty();

        expect(Artisan::call('migrate', [
            '--database' => 'upgrade_units_test',
            '--path' => $preSaleUnits,
            '--force' => true,
        ]))->toBe(0);

        $db = DB::connection('upgrade_units_test');
        $now = now();

        $db->table('users')->insert([
            'name' => 'مالك ترقية الوحدات', 'email' => 'units-owner@example.test',
            'password' => 'x', 'role' => 'owner', 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('categories')->insert([
            'name' => 'الورقيات', 'slug' => 'paper', 'sort_order' => 1,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('products')->insert([
            [
                'category_id' => 1, 'name' => 'أكواب ورقية قبل الوحدات', 'slug' => 'pre-units-cups',
                'sku' => 'PRE-001', 'unit_label' => 'ربطة', 'price' => '6.25',
                'currency' => 'SAR', 'price_type' => 'fixed', 'stock_quantity' => 140,
                'reserved_quantity' => 20, 'low_stock_threshold' => 5, 'status' => 'published',
                'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'category_id' => 1, 'name' => 'منتج مسودة قبل الوحدات', 'slug' => 'pre-units-draft',
                'sku' => 'PRE-002', 'unit_label' => 'حبة', 'price' => null,
                'currency' => 'SAR', 'price_type' => 'inquiry', 'stock_quantity' => 0,
                'reserved_quantity' => 0, 'low_stock_threshold' => 5, 'status' => 'draft',
                'published_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ],
        ]);
        $db->table('orders')->insert([
            'public_reference' => 'SHMRI-PREUNITS01', 'guest_name' => 'عميل قبل الوحدات',
            'guest_phone' => '0501234567', 'fulfillment_method' => 'pickup',
            'status' => 'confirmed', 'payment_status' => 'unpaid',
            'fulfillment_status' => 'unfulfilled', 'return_status' => 'none',
            'reservation_status' => 'active', 'payment_method' => 'cash_on_delivery',
            'currency' => 'SAR', 'subtotal' => '125.00', 'shipping_fee' => '0.00',
            'tax_amount' => '0.00', 'total' => '125.00',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('order_items')->insert([
            'order_id' => 1, 'product_id' => 1, 'sku' => 'PRE-001',
            'name' => 'أكواب ورقية قبل الوحدات', 'unit_label' => 'ربطة',
            'unit_price' => '6.25', 'quantity' => 20, 'line_total' => '125.00',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('stock_movements')->insert([
            [
                'product_id' => 1, 'user_id' => 1, 'order_id' => null, 'type' => 'in',
                'quantity_delta' => 160, 'reserved_delta' => 0,
                'reference' => 'PRE-OPEN', 'note' => 'رصيد قبل الوحدات',
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'product_id' => 1, 'user_id' => null, 'order_id' => 1, 'type' => 'reserve',
                'quantity_delta' => 0, 'reserved_delta' => 20,
                'reference' => 'SHMRI-PREUNITS01', 'note' => 'حجز طلب قبل الوحدات',
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $before = collect(['users', 'categories', 'products', 'orders', 'order_items', 'stock_movements'])
            ->mapWithKeys(fn (string $table): array => [$table => $db->table($table)->count()]);
        expect($before->all())->toBe([
            'users' => 1, 'categories' => 1, 'products' => 2,
            'orders' => 1, 'order_items' => 1, 'stock_movements' => 2,
        ]);

        // Apply the sale-units migration (and anything after it) on top.
        expect(Artisan::call('migrate', [
            '--database' => 'upgrade_units_test',
            '--force' => true,
        ]))->toBe(0);

        foreach ($before as $table => $count) {
            expect($db->table($table)->count())->toBe($count, "row count changed for {$table}");
        }

        $product = $db->table('products')->where('sku', 'PRE-001')->first();
        expect((string) $product->price)->toBe('6.25')
            ->and($product->stock_quantity)->toBe(140)
            ->and($product->reserved_quantity)->toBe(20)
            ->and($product->unit_label)->toBe('ربطة')
            ->and($product->status)->toBe('published');

        $order = $db->table('orders')->first();
        expect($order->public_reference)->toBe('SHMRI-PREUNITS01')
            ->and((string) $order->total)->toBe('125.00')
            ->and($order->reservation_status)->toBe('active');

        // Legacy item: snapshot preserved, backfilled 1 sale unit = 1 base.
        $item = $db->table('order_items')->first();
        expect($item->order_id)->toBe(1)
            ->and($item->product_id)->toBe(1)
            ->and($item->quantity)->toBe(20)
            ->and((string) $item->unit_price)->toBe('6.25')
            ->and($item->sale_unit_id)->toBeNull()
            ->and($item->sale_unit_name)->toBeNull()
            ->and($item->conversion_factor)->toBe(1)
            ->and($item->base_quantity)->toBe(20);

        expect($db->table('stock_movements')->sum('quantity_delta'))->toBe(160)
            ->and($db->table('stock_movements')->sum('reserved_delta'))->toBe(20)
            ->and($db->table('product_sale_units')->count())->toBe(0);
    } finally {
        DB::purge('upgrade_units_test');
        DB::statement('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
    }
});
