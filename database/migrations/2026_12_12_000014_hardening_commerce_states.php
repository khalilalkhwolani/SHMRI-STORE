<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hardening states (no new tables, existing names preserved):
 * - orders.payment_status gains 'partially_paid' (part received, rest due).
 * - payment_attempts.status gains 'partial' / 'overpaid' / 'duplicate'
 *   for clear multi-payment reconciliation.
 * - stock_movements gains damaged_quantity: a 'return_damaged' movement
 *   documents returned-but-unsellable units with zero on-hand/reserved
 *   effect, so damaged goods never re-enter sellable stock implicitly.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_valid CHECK (payment_status IN ('unpaid','pending','paid','partially_paid','failed','refund_pending','refunded','partially_refunded','paid_late_review'))");

        DB::statement('ALTER TABLE payment_attempts DROP CONSTRAINT IF EXISTS payment_attempts_status_valid');
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_status_valid CHECK (status IN ('pending','succeeded','partial','overpaid','duplicate','failed','expired','mismatch','late'))");

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->unsignedInteger('damaged_quantity')->default(0)->after('reserved_delta');
        });

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_nonzero_delta');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_nonzero_delta CHECK (quantity_delta <> 0 OR reserved_delta <> 0 OR damaged_quantity > 0)');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_direction_valid');
        DB::statement(<<<'SQL'
            ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_direction_valid CHECK (
                (type = 'in' AND quantity_delta > 0 AND reserved_delta = 0 AND damaged_quantity = 0) OR
                (type = 'out' AND quantity_delta < 0 AND reserved_delta = 0 AND damaged_quantity = 0) OR
                (type = 'reserve' AND quantity_delta = 0 AND reserved_delta > 0 AND damaged_quantity = 0) OR
                (type = 'release' AND quantity_delta = 0 AND reserved_delta < 0 AND damaged_quantity = 0) OR
                (type = 'issue' AND quantity_delta < 0 AND reserved_delta = quantity_delta AND damaged_quantity = 0) OR
                (type = 'return' AND quantity_delta > 0 AND reserved_delta = 0 AND damaged_quantity = 0) OR
                (type = 'return_damaged' AND quantity_delta = 0 AND reserved_delta = 0 AND damaged_quantity > 0)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_direction_valid');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_nonzero_delta');
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropColumn('damaged_quantity');
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_nonzero_delta CHECK (quantity_delta <> 0 OR reserved_delta <> 0)');
        DB::statement(<<<'SQL'
            ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_direction_valid CHECK (
                (type = 'in' AND quantity_delta > 0 AND reserved_delta = 0) OR
                (type = 'out' AND quantity_delta < 0 AND reserved_delta = 0) OR
                (type = 'reserve' AND quantity_delta = 0 AND reserved_delta > 0) OR
                (type = 'release' AND quantity_delta = 0 AND reserved_delta < 0) OR
                (type = 'issue' AND quantity_delta < 0 AND reserved_delta = quantity_delta) OR
                (type = 'return' AND quantity_delta > 0 AND reserved_delta = 0)
            )
            SQL);

        DB::statement('ALTER TABLE payment_attempts DROP CONSTRAINT IF EXISTS payment_attempts_status_valid');
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_status_valid CHECK (status IN ('pending','succeeded','failed','expired','mismatch','late'))");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_valid CHECK (payment_status IN ('unpaid','pending','paid','failed','refund_pending','refunded','partially_refunded','paid_late_review'))");
    }
};
