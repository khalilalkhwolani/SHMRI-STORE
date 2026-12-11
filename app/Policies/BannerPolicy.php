<?php

namespace App\Policies;

use App\Models\Banner;
use App\Models\User;

class BannerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function view(User $user, Banner $banner): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function update(User $user, Banner $banner): bool
    {
        return $user->hasAnyRole(User::ROLES);
    }

    public function delete(User $user, Banner $banner): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function restore(User $user, Banner $banner): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function forceDelete(User $user, Banner $banner): bool
    {
        return $user->isOwner();
    }
}
