<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Product $product): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin', 'staff'], true);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }
}
