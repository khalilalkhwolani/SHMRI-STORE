<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    // Orders are created by guest checkout only, never manually or deleted.
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    /** Sensitive transitions: owner/admin only, always audited. */
    public function manage(User $user, Order $order): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    /** Warehouse preparation may be done by staff. */
    public function prepare(User $user, Order $order): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }
}
