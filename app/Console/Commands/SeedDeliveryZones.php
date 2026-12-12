<?php

namespace App\Console\Commands;

use App\Models\DeliveryZone;
use Illuminate\Console\Command;

/**
 * Explicit, idempotent seeding of the owner-approved delivery areas
 * (ADR-018, 2026-12-12): الحمدانية، الرحيلي، أبحر، الريان.
 *
 * Safety contract:
 * - Never runs automatically: it is not part of DatabaseSeeder and no
 *   migration calls it, so production is seeded only when the owner or
 *   coordinator runs this command deliberately.
 * - Create-only: a zone that already exists is left completely
 *   untouched, so re-running never overwrites merchant edits (fee,
 *   duration, free-delivery inclusion, active flag, sort order).
 * - No invented values: fee and delivery duration start empty (null).
 *   An announced zone without an approved fee is listed for customers
 *   but a delivery order to it cannot complete until the merchant
 *   approves a fee in the panel. Free-delivery inclusion starts on per
 *   the owner decision and can be switched off per zone in the panel.
 */
class SeedDeliveryZones extends Command
{
    protected $signature = 'shmri:seed-delivery-zones';

    protected $description = 'Create the owner-approved delivery areas (الحمدانية، الرحيلي، أبحر، الريان) if missing; never overwrites existing zones';

    public function handle(): int
    {
        foreach (DeliveryZone::APPROVED_AREA_NAMES as $index => $name) {
            $zone = DeliveryZone::query()->firstOrCreate(
                ['name' => $name],
                [
                    'fee' => null,
                    'delivery_time_text' => null,
                    'free_delivery_included' => true,
                    'is_active' => true,
                    'sort_order' => $index,
                ],
            );

            $this->info($zone->wasRecentlyCreated
                ? "created: {$name} (fee/duration pending merchant approval)"
                : "exists, untouched: {$name}");
        }

        return self::SUCCESS;
    }
}
