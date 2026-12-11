<?php

namespace App\Policies;

use App\Models\StoreSetting;
use App\Models\User;

class StoreSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function view(User $user, StoreSetting $setting): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function update(User $user, StoreSetting $setting): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, StoreSetting $setting): bool
    {
        return false;
    }
}
