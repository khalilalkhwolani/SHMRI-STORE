<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-020: multi-unit commerce. A product keeps ONE shared stock balance
 * in its base unit (products.unit_label, the retail unit). Each sale unit
 * (retail pack, wholesale carton, ...) carries its own approved price and
 * an integer conversion factor to the base unit. A null factor means the
 * factor is not approved yet: the unit can never be sold. Products
 * without sale units keep the legacy price/unit_label behaviour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_sale_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // wholesale | retail | null (unlabelled)
            $table->string('kind', 20)->nullable();
            // Approved price in SAR; null = not approved, never sellable.
            $table->decimal('price', 12, 2)->nullable();
            // Base units contained in one sale unit; null = not approved.
            $table->unsignedInteger('conversion_factor')->nullable();
            // What one unit contains, e.g. «20 ربطة» (display only).
            $table->string('contains_label', 120)->nullable();
            $table->unsignedInteger('min_order_quantity')->nullable();
            $table->unsignedInteger('order_multiple')->nullable();
            $table->boolean('is_available')->default(true);
            $table->boolean('is_default')->default(false);
            // True while the institution still has to approve price/factor
            // (e.g. values extracted from the catalog file). Sellable only
            // when the owner clears it in the admin panel.
            $table->boolean('pending_approval')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'sort_order']);
            $table->unique(['product_id', 'name']);
        });

        DB::statement("ALTER TABLE product_sale_units ADD CONSTRAINT product_sale_units_kind_valid CHECK (kind IS NULL OR kind IN ('wholesale', 'retail'))");
        DB::statement('ALTER TABLE product_sale_units ADD CONSTRAINT product_sale_units_price_nonnegative CHECK (price IS NULL OR price >= 0)');
        DB::statement('ALTER TABLE product_sale_units ADD CONSTRAINT product_sale_units_factor_positive CHECK (conversion_factor IS NULL OR conversion_factor >= 1)');
        DB::statement('ALTER TABLE product_sale_units ADD CONSTRAINT product_sale_units_min_positive CHECK (min_order_quantity IS NULL OR min_order_quantity >= 1)');
        DB::statement('ALTER TABLE product_sale_units ADD CONSTRAINT product_sale_units_multiple_positive CHECK (order_multiple IS NULL OR order_multiple >= 1)');

        Schema::table('order_items', function (Blueprint $table): void {
            // Snapshot of the sale unit at purchase time; quantity stays
            // the number of sale units, base_quantity the stock amount.
            $table->foreignId('sale_unit_id')->nullable()->constrained('product_sale_units')->nullOnDelete();
            $table->string('sale_unit_name', 80)->nullable();
            $table->unsignedInteger('conversion_factor')->default(1);
            $table->unsignedInteger('base_quantity')->nullable();
        });

        // Legacy rows: one sale unit = one base unit.
        DB::statement('UPDATE order_items SET base_quantity = quantity WHERE base_quantity IS NULL');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_factor_positive CHECK (conversion_factor >= 1)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_base_quantity_positive CHECK (base_quantity IS NULL OR base_quantity >= 1)');
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sale_unit_id');
            $table->dropColumn(['sale_unit_name', 'conversion_factor', 'base_quantity']);
        });
        Schema::dropIfExists('product_sale_units');
    }
};
