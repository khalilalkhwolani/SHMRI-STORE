<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function view(User $user, Category $category): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function update(User $user, Category $category): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function restore(User $user, Category $category): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function forceDelete(User $user, Category $category): bool
    {
        return $user->isOwner();
    }
}
