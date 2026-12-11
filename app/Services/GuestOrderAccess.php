<?php

namespace App\Services;

use App\Models\Order;

/**
 * Protected guest order access. The raw token is >=256 bits of randomness,
 * shown to the guest once, and stored only as a SHA-256 hash. It is never
 * placed in a URL (no log/referrer leakage): the guest submits it via a
 * POST form, then a short-lived session grant carries the access.
 * Phone matching is an extra factor only — never proof of ownership.
 */
class GuestOrderAccess
{
    public function __construct(private readonly StoreSettings $settings) {}

    /** Issue a fresh token; returns the raw value (shown once, never stored). */
    public function issue(Order $order): string
    {
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $order->forceFill([
            'guest_token_hash' => hash('sha256', $raw),
            'guest_token_expires_at' => now()->addDays(max(1, (int) $this->settings->get('guest_token_expiry_days', 30))),
            'guest_token_revoked_at' => null,
        ])->save();

        return $raw;
    }

    public function revoke(Order $order): void
    {
        $order->forceFill([
            'guest_token_hash' => null,
            'guest_token_revoked_at' => now(),
        ])->save();
    }

    public function verify(Order $order, string $rawToken, ?string $phone = null): bool
    {
        if ($order->guest_token_hash === null || $order->guest_token_revoked_at !== null) {
            return false;
        }
        if ($order->guest_token_expires_at !== null && $order->guest_token_expires_at->isPast()) {
            return false;
        }
        if (! hash_equals($order->guest_token_hash, hash('sha256', trim($rawToken)))) {
            return false;
        }
        // Optional extra factor only; a matching phone alone proves nothing.
        if ($phone !== null && trim($phone) !== '' && self::normalizePhone($phone) !== self::normalizePhone($order->guest_phone)) {
            return false;
        }

        return true;
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '966')) {
            $digits = '0'.substr($digits, 3);
        }

        return $digits;
    }

    /** Saudi mobile format: 05xxxxxxxx (also accepts +9665xxxxxxxx input). */
    public static function isValidSaudiMobile(string $phone): bool
    {
        return (bool) preg_match('/^05\d{8}$/', self::normalizePhone($phone));
    }
}
