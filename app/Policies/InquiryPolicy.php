<?php

namespace App\Policies;

use App\Models\Inquiry;
use App\Models\User;

class InquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Inquiry $inquiry): bool
    {
        return $user->is_active;
    }

    public function update(User $user, Inquiry $inquiry): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin', 'staff'], true);
    }

    public function delete(User $user, Inquiry $inquiry): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['owner', 'admin'], true);
    }
}
