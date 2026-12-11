<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Commerce core (Implemented/Tested in development; NOT Activated in
 * production — sales stay blocked server-side until the compliance gate).
 *
 * Deliberately NO customer_id: V1 is guest checkout only. Guest data is
 * stored structured (name/phone/email/address) so a future customer
 * account can be linked by verified data without a fake foreign key now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            // Random, non-sequential public reference (never the numeric id).
            $table->string('public_reference', 32)->unique();
            $table->string('guest_name', 120);
            $table->string('guest_phone', 20);
            $table->string('guest_email', 190)->nullable();
            $table->string('guest_city', 80)->nullable();
            $table->text('guest_address')->nullable();
            $table->text('guest_notes')->nullable();
            $table->string('fulfillment_method', 20); // pickup | delivery
            $table->string('shipping_zone', 120)->nullable();
            // Separate state machines: order / payment / fulfillment / return.
            $table->string('status', 20)->default('pending');
            $table->string('payment_status', 30)->default('unpaid');
            $table->string('fulfillment_status', 20)->default('unfulfilled');
            $table->string('return_status', 20)->default('none');
            $table->string('reservation_status', 20)->default('none');
            $table->string('payment_method', 40)->nullable();
            $table->char('currency', 3)->default('SAR');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('shipping_fee', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('tax_rate_percent', 5, 2)->nullable();
            $table->boolean('prices_include_tax')->default(false);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 190)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('return_requested_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason', 190)->nullable();
            // Guest access token: SHA-256 hash only, never the raw token.
            $table->char('guest_token_hash', 64)->nullable()->unique();
            $table->timestamp('guest_token_expires_at')->nullable();
            $table->timestamp('guest_token_revoked_at')->nullable();
            // Idempotency bound to the actor session scope + content fingerprint.
            $table->char('idempotency_scope_hash', 64)->nullable();
            $table->char('idempotency_key_hash', 64)->nullable();
            $table->char('content_fingerprint', 64)->nullable();
            $table->timestamp('policy_accepted_at')->nullable();
            $table->text('policy_text_snapshot')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->unique(['idempotency_scope_hash', 'idempotency_key_hash']);
            $table->index(['status', 'created_at']);
            $table->index(['payment_status', 'created_at']);
            $table->index(['reservation_status', 'reservation_expires_at']);
            $table->index('guest_phone');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedInteger('reserved_quantity')->default(0)->after('stock_quantity');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            // quantity_delta remains the ON-HAND delta; reserved_delta is the
            // separate effect on reserved stock (reserve/release/issue).
            $table->integer('reserved_delta')->default(0)->after('quantity_delta');
            $table->foreignId('order_id')->nullable()->after('user_id')->constrained('orders')->nullOnDelete();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Historical snapshots: later catalog edits never rewrite orders.
            $table->string('sku', 80);
            $table->string('name', 180);
            $table->string('unit_label', 50);
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
            $table->index('order_id');
        });

        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('method', 40);
            $table->string('status', 20)->default('pending');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('SAR');
            $table->string('provider_reference', 120)->nullable();
            $table->string('failure_reason', 190)->nullable();
            // Sanitized summary only: never secrets, card data or raw tokens.
            $table->jsonb('payload_summary')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
            $table->index(['provider', 'provider_reference']);
        });

        Schema::create('order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('field', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reason', 190)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['order_id', 'created_at']);
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_reserved_nonnegative CHECK (reserved_quantity >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_reserved_within_stock CHECK (reserved_quantity <= stock_quantity)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('pending','confirmed','completed','cancelled','expired'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_valid CHECK (payment_status IN ('unpaid','pending','paid','failed','refund_pending','refunded','partially_refunded','paid_late_review'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_status_valid CHECK (fulfillment_status IN ('unfulfilled','preparing','shipped','delivered','picked_up','returned'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_return_status_valid CHECK (return_status IN ('none','requested','approved','rejected','received','closed'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_reservation_status_valid CHECK (reservation_status IN ('none','active','released','issued','expired'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_method_valid CHECK (fulfillment_method IN ('pickup','delivery'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_nonnegative CHECK (subtotal >= 0 AND shipping_fee >= 0 AND tax_amount >= 0 AND total >= 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_positive CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_amounts_nonnegative CHECK (unit_price >= 0 AND line_total >= 0)');
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_status_valid CHECK (status IN ('pending','succeeded','failed','expired','mismatch','late'))");
        DB::statement('ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_amount_nonnegative CHECK (amount >= 0)');
        DB::statement('CREATE UNIQUE INDEX payment_attempts_provider_reference_unique ON payment_attempts (provider, provider_reference) WHERE provider_reference IS NOT NULL');

        // Widen stock_movements for reserve/release/issue/return movements.
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_nonzero_delta');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_direction_valid');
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
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_direction_valid');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_nonzero_delta');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_nonzero_delta CHECK (quantity_delta <> 0)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_direction_valid CHECK ((type = 'in' AND quantity_delta > 0) OR (type = 'out' AND quantity_delta < 0))");
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('order_items');
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn('reserved_delta');
        });
        Schema::dropIfExists('orders');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_reserved_within_stock');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_reserved_nonnegative');
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('reserved_quantity');
        });
    }
};
