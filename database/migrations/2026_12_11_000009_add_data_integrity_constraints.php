<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_price_nonnegative CHECK (price IS NULL OR price >= 0)");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_stock_nonnegative CHECK (stock_quantity >= 0)");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_low_stock_nonnegative CHECK (low_stock_threshold >= 0)");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_price_type_valid CHECK (price_type IN ('inquiry', 'fixed'))");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_fixed_price_required CHECK (price_type <> 'fixed' OR price IS NOT NULL)");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_status_valid CHECK (status IN ('draft', 'published', 'archived'))");
        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT inquiries_quantity_positive CHECK (quantity IS NULL OR quantity >= 1)");
        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT inquiries_status_valid CHECK (status IN ('new', 'in_progress', 'answered', 'closed'))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_nonzero_delta CHECK (quantity_delta <> 0)");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_direction_valid CHECK ((type = 'in' AND quantity_delta > 0) OR (type = 'out' AND quantity_delta < 0))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_valid CHECK (role IN ('owner', 'admin', 'staff'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_valid');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_direction_valid');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_nonzero_delta');
        DB::statement('ALTER TABLE inquiries DROP CONSTRAINT IF EXISTS inquiries_status_valid');
        DB::statement('ALTER TABLE inquiries DROP CONSTRAINT IF EXISTS inquiries_quantity_positive');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_status_valid');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_fixed_price_required');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_price_type_valid');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_low_stock_nonnegative');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_stock_nonnegative');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_price_nonnegative');
    }
};
