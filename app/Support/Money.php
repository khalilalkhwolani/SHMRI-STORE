<?php

namespace App\Support;

/**
 * Money as integer minor units (halalas). No floating point anywhere in
 * commerce totals; decimal strings only at the database/display boundary.
 */
final class Money
{
    public static function toMinor(string|int|null $decimal): int
    {
        if ($decimal === null || $decimal === '') {
            return 0;
        }
        $value = trim((string) $decimal);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        $minor = ((int) $whole) * 100 + (int) $fraction;

        return $negative ? -$minor : $minor;
    }

    public static function toDecimal(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return $sign.intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Tax on an amount: round half up to the nearest halala. */
    public static function percentOf(int $minor, string $ratePercent): int
    {
        // rate with up to 2 decimals -> basis points of a percent (x100).
        $rateMinor = self::toMinor($ratePercent); // e.g. 15.00% -> 1500

        return intdiv($minor * $rateMinor + 5000, 10000);
    }

    /** Tax portion already included in a tax-inclusive amount. */
    public static function includedPercent(int $minor, string $ratePercent): int
    {
        $rateMinor = self::toMinor($ratePercent);
        if ($rateMinor <= 0) {
            return 0;
        }
        $net = intdiv($minor * 10000 + intdiv(10000 + $rateMinor, 2), 10000 + $rateMinor);

        return $minor - $net;
    }
}
