<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two-level category hierarchy (ADR-019): three main categories
 * (البلاستيك، الورقيات، المنظفات) with the existing categories as
 * children. `parent_id` is nullable — null means a main/root category —
 * and existing slugs, products and links are untouched, so no redirect
 * is needed. `sort_order` already exists since the categories table was
 * created and is reused for ordering inside each level.
 *
 * Reversible: down() drops the foreign key, the check constraint and
 * the column only; no category or product row is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'parent_id')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->foreignId('parent_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('categories')
                    // Hard-deleting a parent promotes its children to
                    // root instead of deleting or orphaning them.
                    ->nullOnDelete();
                $table->index(['parent_id', 'sort_order'], 'categories_parent_sort_index');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE categories ADD CONSTRAINT categories_parent_not_self_check '
                .'CHECK (parent_id IS NULL OR parent_id <> id)'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE categories DROP CONSTRAINT IF EXISTS categories_parent_not_self_check');
        }

        if (Schema::hasColumn('categories', 'parent_id')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->dropIndex('categories_parent_sort_index');
                $table->dropConstrainedForeignId('parent_id');
            });
        }
    }
};
