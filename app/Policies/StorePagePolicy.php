<?php

namespace App\Policies;

use App\Models\StorePage;
use App\Models\User;

class StorePagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, StorePage $page): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin', 'staff'], true);
    }

    public function update(User $user, StorePage $page): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, StorePage $page): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }
}
