<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Private owner/admin storefront preview session manager.
 * Allows authenticated owners/admins to inspect draft products and pending
 * categories across the live storefront without exposing unapproved data to
 * public visitors.
 */
class OwnerPreview
{
    public const SESSION_KEY = 'shmri_owner_preview';

    public function isAuthorized(?User $user): bool
    {
        return $user !== null
            && $user->is_active
            && in_array($user->role, ['owner', 'admin'], true);
    }

    public function isActive(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        return $request->session()->get(self::SESSION_KEY) === true
            && $this->isAuthorized($request->user());
    }

    public function enter(Request $request): void
    {
        $request->session()->put(self::SESSION_KEY, true);
    }

    public function exit(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
