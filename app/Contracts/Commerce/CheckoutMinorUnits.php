<?php

namespace App\Contracts\Commerce;

use InvalidArgumentException;

/** Converts only the canonical four-place decimal from the frozen accepted-order policy. */
final class CheckoutMinorUnits
{
    public static function fromAcceptedDecimal(mixed $decimal, mixed $minorUnits): int
    {
        // The upstream accepted-order value has four decimal places. Refuse
        // unrepresentable scales and malformed values before any arithmetic.
        if (! is_int($minorUnits) || $minorUnits < 0 || $minorUnits > 4
            || ! is_string($decimal) || preg_match('/\A(0|[1-9][0-9]{0,15})\.([0-9]{4})\z/', $decimal, $parts) !== 1
            || substr($parts[2], $minorUnits) !== str_repeat('0', 4 - $minorUnits)) {
            throw self::invalid();
        }

        // Concatenation preserves precision. Discard only trailing zeroes that
        // the approved currency scale cannot represent; never round or coerce.
        $digits = ltrim($parts[1].substr($parts[2], 0, $minorUnits), '0');
        $max = (string) CheckoutRequest::MAX_AMOUNT_MINOR;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw self::invalid();
        }

        return (int) $digits;
    }

    private static function invalid(): InvalidArgumentException
    {
        return new InvalidArgumentException('Invalid accepted checkout amount.');
    }
}
