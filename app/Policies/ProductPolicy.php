<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function view(User $user, Product $product): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function update(User $user, Product $product): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function restore(User $user, Product $product): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function forceDelete(User $user, Product $product): bool
    {
        return $user->isOwner();
    }

    /**
     * Stock adjustment is sensitive: owner/admin only, always audited.
     */
    public function adjustStock(User $user, Product $product): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }
}
