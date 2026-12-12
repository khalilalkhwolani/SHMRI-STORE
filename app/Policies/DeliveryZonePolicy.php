<?php

namespace App\Policies;

use App\Models\DeliveryZone;
use App\Models\User;

/** Delivery zones/fees are commercial settings: owner/admin only. */
class DeliveryZonePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function view(User $user, DeliveryZone $zone): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function update(User $user, DeliveryZone $zone): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function delete(User $user, DeliveryZone $zone): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }
}
