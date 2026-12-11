<?php

namespace App\Policies;

use App\Models\Banner;
use App\Models\User;

class BannerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Banner $banner): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin', 'staff'], true);
    }

    public function update(User $user, Banner $banner): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Banner $banner): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }
}
