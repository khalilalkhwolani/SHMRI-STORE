<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes append-only audit entries for sensitive operations.
 * Secrets are never stored: sensitive keys are stripped before persistence.
 */
class AuditLogger
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = ['password', 'password_confirmation', 'remember_token', 'token', 'secret', 'api_key', 'guest_token_hash', 'idempotency_key_hash', 'idempotency_scope_hash', 'content_fingerprint'];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(string $action, ?Model $auditable = null, ?array $oldValues = null, ?array $newValues = null, ?User $actor = null): AuditLog
    {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $request = request();

        return AuditLog::query()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'auditable_type' => $auditable !== null ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $this->sanitize($oldValues),
            'new_values' => $this->sanitize($newValues),
            'ip_address' => $request !== null && $request->ip() !== null ? $request->ip() : null,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = $this->sanitize($value);
            }
        }

        return $values;
    }
}
