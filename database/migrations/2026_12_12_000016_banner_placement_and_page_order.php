<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (UX): the home hero and the offers strip are managed content.
 * Banners gain a placement (`hero` = main banner, `strip` = offers strip)
 * and an optional button label; store pages gain a display order for the
 * footer/policy links. Existing banners stay in the strip (previous
 * behaviour) and presentation isolation (`is_presentation`) is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->string('placement', 16)->default('strip');
            $table->string('button_label', 80)->nullable();
            $table->index(['placement', 'is_active', 'sort_order']);
        });
        DB::statement("ALTER TABLE banners ADD CONSTRAINT banners_placement_check CHECK (placement IN ('hero', 'strip'))");

        Schema::table('store_pages', function (Blueprint $table): void {
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->index(['is_published', 'sort_order']);
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE banners DROP CONSTRAINT IF EXISTS banners_placement_check');
        Schema::table('banners', function (Blueprint $table): void {
            $table->dropIndex(['placement', 'is_active', 'sort_order']);
            $table->dropColumn(['placement', 'button_label']);
        });
        Schema::table('store_pages', function (Blueprint $table): void {
            $table->dropIndex(['is_published', 'sort_order']);
            $table->dropColumn('sort_order');
        });
    }
};
