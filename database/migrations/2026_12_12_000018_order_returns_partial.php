<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 7 (orders / after-sales): partial returns.
 *
 * - `order_returns`: one receipt event per partial/full return receipt,
 *   idempotent per order (idempotency_key_hash unique per order, content
 *   fingerprint rejects key reuse with different content). The refund,
 *   when booked with the receipt, links to its collection-ledger row
 *   (`order_payment_records`) — money never moves outside the ledger.
 * - `order_return_items`: per order-item sound/damaged quantities.
 *   Sound units restock through InventoryService; damaged units are
 *   documented and never restock. Cumulative returned quantity per item
 *   can never exceed the sold quantity (enforced in OrderService under
 *   the order-row lock; CHECKs here keep quantities sane).
 * - `orders.return_status` gains `partially_received`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('refund_record_id')->nullable()
                ->constrained('order_payment_records')->nullOnDelete();
            $table->string('idempotency_key_hash', 64);
            $table->string('content_fingerprint', 64);
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->string('note', 190)->nullable();
            $table->timestamp('received_at');
            $table->timestamps();
            $table->unique(['order_id', 'idempotency_key_hash']);
        });
        DB::statement('ALTER TABLE order_returns ADD CONSTRAINT order_returns_refund_nonnegative CHECK (refund_amount IS NULL OR refund_amount >= 0)');

        Schema::create('order_return_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_return_id')->constrained('order_returns')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedInteger('quantity_sound')->default(0);
            $table->unsignedInteger('quantity_damaged')->default(0);
            $table->timestamps();
            $table->unique(['order_return_id', 'order_item_id']);
        });
        DB::statement('ALTER TABLE order_return_items ADD CONSTRAINT order_return_items_positive CHECK (quantity_sound + quantity_damaged > 0)');

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_return_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_return_status_valid CHECK (return_status IN ('none','requested','approved','rejected','partially_received','received','closed'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_return_status_valid');
        DB::statement("UPDATE orders SET return_status = 'approved' WHERE return_status = 'partially_received'");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_return_status_valid CHECK (return_status IN ('none','requested','approved','rejected','received','closed'))");
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
    }
};
