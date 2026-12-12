<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Contracts\Session\Session;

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

    /**
     * Grant this browser session access to the order, bound to the CURRENT
     * token. Revoking or reissuing the token changes/removes the stored
     * hash, so every previously granted session fails validation at once.
     */
    public function grantSession(Session $session, Order $order): void
    {
        $session->put('guest_order_access.'.$order->public_reference, [
            'expires' => now()->addHours(2)->timestamp,
            'fingerprint' => self::fingerprint($order),
        ]);
    }

    /**
     * Validate a session grant against the order's current token state.
     * Legacy grants (plain expiry timestamp, still written by the checkout
     * and fake-payment controllers) are accepted only while the token that
     * existed when the grant was issued is still the current one: revoke
     * clears the hash, and a reissue moves the token issue time past the
     * grant issue time. New code must use grantSession() instead.
     */
    public function sessionGrantValid(mixed $grant, Order $order): bool
    {
        if ($order->guest_token_hash === null || $order->guest_token_revoked_at !== null) {
            return false;
        }
        if ($order->guest_token_expires_at !== null && $order->guest_token_expires_at->isPast()) {
            return false;
        }

        if (is_array($grant)) {
            return isset($grant['expires'], $grant['fingerprint'])
                && is_int($grant['expires']) && $grant['expires'] > now()->timestamp
                && is_string($grant['fingerprint'])
                && hash_equals(self::fingerprint($order), $grant['fingerprint']);
        }

        if (is_int($grant) && $grant > now()->timestamp && $order->guest_token_expires_at !== null) {
            $grantIssuedAt = $grant - 2 * 3600;
            $tokenIssuedAt = $order->guest_token_expires_at->timestamp
                - max(1, (int) $this->settings->get('guest_token_expiry_days', 30)) * 86400;

            // 2s tolerance for second-precision timestamps at checkout,
            // where the token is issued moments before the grant.
            return $tokenIssuedAt <= $grantIssuedAt + 2;
        }

        return false;
    }

    private static function fingerprint(Order $order): string
    {
        return hash('sha256', (string) $order->guest_token_hash);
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
