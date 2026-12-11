<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function update(User $user, User $target): bool
    {
        if ($user->isOwner()) {
            return true;
        }

        // Admins may manage staff/admin accounts, never owner accounts.
        return $user->isAdmin() && $target->role !== 'owner';
    }

    public function delete(User $user, User $target): bool
    {
        return $user->isOwner() && $user->id !== $target->id;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
