<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    public const ROLES = ['owner', 'admin', 'staff'];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // The store must never lose its last active owner.
        static::updating(function (User $user): void {
            $wasActiveOwner = $user->getOriginal('role') === 'owner' && (bool) $user->getOriginal('is_active');
            $staysActiveOwner = $user->role === 'owner' && (bool) $user->is_active;

            if ($wasActiveOwner && ! $staysActiveOwner && ! static::anotherActiveOwnerExists($user)) {
                throw ValidationException::withMessages([
                    'role' => 'لا يمكن تعطيل أو تخفيض دور آخر مالك نشط في المتجر.',
                ]);
            }
        });

        static::deleting(function (User $user): void {
            if (($user->getOriginal('role') ?? $user->role) === 'owner' && (bool) ($user->getOriginal('is_active') ?? $user->is_active) && ! static::anotherActiveOwnerExists($user)) {
                throw ValidationException::withMessages([
                    'role' => 'لا يمكن حذف آخر مالك نشط في المتجر.',
                ]);
            }
        });
    }

    private static function anotherActiveOwnerExists(User $user): bool
    {
        return static::query()
            ->where('role', 'owner')
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->exists();
    }

    public function isOwner(): bool
    {
        return $this->is_active && $this->role === 'owner';
    }

    public function isAdmin(): bool
    {
        return $this->is_active && $this->role === 'admin';
    }

    public function isStaff(): bool
    {
        return $this->is_active && $this->role === 'staff';
    }

    /**
     * @param  list<string>  $roles
     */
    public function hasAnyRole(array $roles): bool
    {
        return $this->is_active && in_array($this->role, $roles, true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasAnyRole(self::ROLES);
    }
}
