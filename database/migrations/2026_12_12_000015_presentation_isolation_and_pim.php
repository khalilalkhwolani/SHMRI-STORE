<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Structural isolation of presentation/demo data from merchant data, plus
 * structured PIM fields on products.
 *
 * - `is_presentation` marks every presentation/demo record. Storefront
 *   scopes exclude them outside presentation mode and always in
 *   production; catalog export never includes them and bundle import
 *   refuses them.
 * - Presentation copies of merchant products link back through
 *   `presentation_source_id`; presentation prices/stock/orders live only
 *   on the copies, never on merchant rows.
 * - PIM: size/color/pack quantity/price unit are structured nullable
 *   fields (null = not applicable / not configured, never assumed);
 *   min order quantity and order multiple are nullable (null = disabled).
 * - `stock_tracked=false` means the balance is unknown (e.g. photo
 *   import); such a product can never be purchased until the merchant
 *   records a known balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('is_presentation')->default(false)->index();
            $table->foreignId('presentation_source_id')->nullable()
                ->constrained('products')->nullOnDelete();
            // Generated presentation price on a copy; lets the sync tell an
            // untouched generated price apart from an owner-edited one.
            $table->decimal('presentation_price', 12, 2)->nullable();
            $table->string('size_label', 80)->nullable();
            $table->string('color_label', 80)->nullable();
            $table->unsignedInteger('pack_quantity')->nullable();
            $table->string('price_unit_label', 50)->nullable();
            $table->unsignedInteger('min_order_quantity')->nullable();
            $table->unsignedInteger('order_multiple')->nullable();
            $table->boolean('stock_tracked')->default(true);
        });

        foreach (['categories', 'banners', 'store_pages', 'orders', 'inquiries'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->boolean('is_presentation')->default(false)->index();
            });
        }

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_pack_quantity_positive CHECK (pack_quantity IS NULL OR pack_quantity >= 1)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_min_order_positive CHECK (min_order_quantity IS NULL OR min_order_quantity >= 1)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_order_multiple_positive CHECK (order_multiple IS NULL OR order_multiple >= 1)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_presentation_source_not_self CHECK (presentation_source_id IS NULL OR presentation_source_id <> id)');
        // One presentation copy per merchant product.
        DB::statement('CREATE UNIQUE INDEX products_presentation_source_unique ON products (presentation_source_id) WHERE presentation_source_id IS NOT NULL');

        // Backfill legacy labelled demo records so the isolation scopes
        // cover data seeded before this migration.
        DB::statement("UPDATE products SET is_presentation = true WHERE sku LIKE 'DEMO-%'");
        DB::statement("UPDATE categories SET is_presentation = true WHERE slug = 'demo-category'");
        DB::statement("UPDATE banners SET is_presentation = true WHERE title = 'بنر تجريبي'");
        DB::statement("UPDATE store_pages SET is_presentation = true WHERE slug = 'demo-page'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS products_presentation_source_unique');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_presentation_source_not_self');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_order_multiple_positive');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_min_order_positive');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_pack_quantity_positive');

        foreach (['categories', 'banners', 'store_pages', 'orders', 'inquiries'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('is_presentation');
            });
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('presentation_source_id');
            $table->dropColumn([
                'is_presentation', 'presentation_price', 'size_label', 'color_label',
                'pack_quantity', 'price_unit_label', 'min_order_quantity',
                'order_multiple', 'stock_tracked',
            ]);
        });
    }
};
