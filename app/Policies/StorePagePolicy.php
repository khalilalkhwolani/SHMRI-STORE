<?php

namespace App\Policies;

use App\Models\StorePage;
use App\Models\User;

class StorePagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function view(User $user, StorePage $page): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function update(User $user, StorePage $page): bool
    {
        // Presentation records are isolated; they are never edited by hand.
        return ! $page->is_presentation && $user->hasAnyRole(User::ROLES);
    }

    public function delete(User $user, StorePage $page): bool
    {
        return ! $page->is_presentation && $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function restore(User $user, StorePage $page): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function forceDelete(User $user, StorePage $page): bool
    {
        return $user->isOwner();
    }
}
