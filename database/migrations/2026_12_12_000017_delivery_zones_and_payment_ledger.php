<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 5 (shipping/delivery) + Stage 6 (payment/collection):
 *
 * - `delivery_zones`: structured zones/fees/durations managed in Filament.
 *   Replaces the `shipping_zones` JSON setting as the primary interface;
 *   existing JSON values are migrated row-for-row (name + fee preserved,
 *   active, not included in free delivery until the merchant selects the
 *   zone). A zone with `fee = NULL` has NO approved fee and is never
 *   selectable/checkout-able — absence of a fee is not free delivery.
 * - `order_payment_records`: collection/refund ledger. Every amount
 *   received or returned is a row (amount, method, reference, actor,
 *   time); the remaining balance is computed server-side from the ledger.
 *   Successful provider attempts are backfilled as collection rows linked
 *   to their attempt, and legacy manually-paid orders get an opening
 *   collection row so their balance stays correct.
 * - Fulfilment gains delivery_failed / refused / returned_to_warehouse;
 *   orders snapshot the zone id, applied free delivery and delivery time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            // NULL = no merchant-approved fee yet: zone is not offered.
            $table->decimal('fee', 12, 2)->nullable();
            $table->string('delivery_time_text', 190)->nullable();
            $table->boolean('free_delivery_included')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE delivery_zones ADD CONSTRAINT delivery_zones_fee_nonnegative CHECK (fee IS NULL OR fee >= 0)');

        // Migrate the legacy JSON setting, preserving every configured
        // zone/fee exactly. Invalid entries are skipped, never invented.
        $legacy = DB::table('store_settings')->where('key', 'shipping_zones')->value('value');
        if (is_string($legacy) && trim($legacy) !== '') {
            $decoded = json_decode($legacy, true);
            if (is_array($decoded)) {
                $sort = 0;
                foreach ($decoded as $zone) {
                    if (! is_array($zone) || ! isset($zone['name'], $zone['fee'])
                        || ! is_numeric($zone['fee']) || (float) $zone['fee'] < 0
                        || trim((string) $zone['name']) === '') {
                        continue;
                    }
                    DB::table('delivery_zones')->insertOrIgnore([
                        'name' => mb_substr(trim((string) $zone['name']), 0, 120),
                        'fee' => number_format((float) $zone['fee'], 2, '.', ''),
                        'delivery_time_text' => isset($zone['delivery_time_text'])
                            ? mb_substr((string) $zone['delivery_time_text'], 0, 190) : null,
                        'free_delivery_included' => false,
                        'is_active' => true,
                        'sort_order' => $sort++,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('delivery_zone_id')->nullable()->after('shipping_zone')
                ->constrained('delivery_zones')->nullOnDelete();
            $table->boolean('free_delivery_applied')->default(false)->after('shipping_fee');
            $table->string('delivery_time_snapshot', 190)->nullable()->after('free_delivery_applied');
            $table->string('delivery_failure_reason', 190)->nullable();
        });

        // 'returned_to_warehouse' is 21 chars: widen from varchar(20).
        DB::statement('ALTER TABLE orders ALTER COLUMN fulfillment_status TYPE varchar(30)');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_fulfillment_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_status_valid CHECK (fulfillment_status IN ('unfulfilled','preparing','shipped','delivered','picked_up','returned','delivery_failed','refused','returned_to_warehouse'))");
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_reservation_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_reservation_status_valid CHECK (reservation_status IN ('none','active','released','issued','expired','returned'))");

        Schema::create('order_payment_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_attempt_id')->nullable()->unique()
                ->constrained('payment_attempts')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // collection | refund
            $table->string('method', 40);
            $table->decimal('amount', 12, 2);
            $table->string('reference', 120)->nullable();
            $table->string('note', 190)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->index(['order_id', 'recorded_at']);
        });
        DB::statement("ALTER TABLE order_payment_records ADD CONSTRAINT order_payment_records_type_valid CHECK (type IN ('collection','refund'))");
        DB::statement('ALTER TABLE order_payment_records ADD CONSTRAINT order_payment_records_amount_positive CHECK (amount > 0)');
        // One manual record per reference per order/type: a repeated
        // transfer notice can never be booked twice.
        DB::statement('CREATE UNIQUE INDEX order_payment_records_reference_unique ON order_payment_records (order_id, type, reference) WHERE reference IS NOT NULL');

        // Backfill: provider money actually received becomes ledger rows.
        DB::statement(<<<'SQL'
            INSERT INTO order_payment_records
                (order_id, payment_attempt_id, user_id, type, method, amount, reference, note, recorded_at, created_at, updated_at)
            SELECT order_id, id, NULL, 'collection', provider, amount, provider_reference,
                   'ترحيل محاولة دفع ناجحة إلى سجل التحصيل',
                   COALESCE(processed_at, created_at), created_at, updated_at
            FROM payment_attempts
            WHERE status IN ('succeeded', 'partial', 'overpaid') AND amount > 0
            SQL);

        // Backfill: legacy orders marked paid manually (no attempt, no
        // ledger) keep a correct balance via an opening collection row.
        DB::statement(<<<'SQL'
            INSERT INTO order_payment_records
                (order_id, payment_attempt_id, user_id, type, method, amount, reference, note, recorded_at, created_at, updated_at)
            SELECT o.id, NULL, NULL, 'collection', COALESCE(o.payment_method, 'cash_on_delivery'),
                   o.total, NULL, 'رصيد افتتاحي: دفع مؤكد قبل سجل التحصيل',
                   o.updated_at, o.updated_at, o.updated_at
            FROM orders o
            WHERE o.payment_status IN ('paid', 'refund_pending', 'refunded', 'partially_refunded')
              AND o.total > 0
              AND NOT EXISTS (SELECT 1 FROM order_payment_records r WHERE r.order_id = o.id)
            SQL);
        DB::statement(<<<'SQL'
            INSERT INTO order_payment_records
                (order_id, payment_attempt_id, user_id, type, method, amount, reference, note, recorded_at, created_at, updated_at)
            SELECT o.id, NULL, NULL, 'refund', COALESCE(o.payment_method, 'cash_on_delivery'),
                   o.total, NULL, 'رصيد افتتاحي: استرداد مؤكد قبل سجل التحصيل',
                   o.updated_at, o.updated_at, o.updated_at
            FROM orders o
            WHERE o.payment_status = 'refunded' AND o.total > 0
              AND NOT EXISTS (SELECT 1 FROM order_payment_records r WHERE r.order_id = o.id AND r.type = 'refund')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payment_records');
        // 'returned_to_warehouse' is 21 chars: widen from varchar(20).
        DB::statement('ALTER TABLE orders ALTER COLUMN fulfillment_status TYPE varchar(30)');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_fulfillment_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_status_valid CHECK (fulfillment_status IN ('unfulfilled','preparing','shipped','delivered','picked_up','returned'))");
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_reservation_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_reservation_status_valid CHECK (reservation_status IN ('none','active','released','issued','expired'))");
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_zone_id');
            $table->dropColumn(['free_delivery_applied', 'delivery_time_snapshot', 'delivery_failure_reason']);
        });
        Schema::dropIfExists('delivery_zones');
    }
};
