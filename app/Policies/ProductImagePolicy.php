<?php

namespace App\Policies;

use App\Models\ProductImage;
use App\Models\User;

class ProductImagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function view(User $user, ProductImage $image): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function update(User $user, ProductImage $image): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function delete(User $user, ProductImage $image): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function restore(User $user, ProductImage $image): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function forceDelete(User $user, ProductImage $image): bool
    {
        return $user->isOwner();
    }
}
