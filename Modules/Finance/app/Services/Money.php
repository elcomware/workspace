<?php

namespace Modules\Finance\Services;

use InvalidArgumentException;

/** Exact money arithmetic on strings with four decimals (bcmath). Never floats. */
final class Money
{
    public const int SCALE = 4;

    /** Turns a number, numeric string or database value into a plain decimal string with four decimals. */
    public static function of(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '0.0000';
        }
        if (is_float($value)) {
            $value = number_format($value, self::SCALE, '.', '');
        }
        $text = trim((string) $value);
        if (preg_match('/^-?\d+(\.\d+)?$/', $text) !== 1) {
            if (is_numeric($text)) {
                $text = number_format((float) $text, self::SCALE, '.', '');
            } else {
                throw new InvalidArgumentException('Not a money amount: '.$text);
            }
        }

        return bcadd(self::num($text), '0', self::SCALE);
    }

    /**
     * @return numeric-string
     */
    private static function num(string $value): string
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Not a money amount: '.$value);
        }

        return $value;
    }

    public static function add(string $a, string $b): string
    {
        return bcadd(self::num($a), self::num($b), self::SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub(self::num($a), self::num($b), self::SCALE);
    }

    /** -1, 0 or 1. */
    public static function cmp(string $a, string $b): int
    {
        return bccomp(self::num($a), self::num($b), self::SCALE);
    }

    public static function isZero(string $a): bool
    {
        return bccomp(self::num($a), '0', self::SCALE) === 0;
    }

    public static function isPositive(string $a): bool
    {
        return bccomp(self::num($a), '0', self::SCALE) > 0;
    }

    public static function negate(string $a): string
    {
        return bcmul(self::num($a), '-1', self::SCALE);
    }

    public static function abs(string $a): string
    {
        return bccomp(self::num($a), '0', self::SCALE) < 0 ? self::negate($a) : $a;
    }

    /** A sentence-ready amount such as "5 000 F CFA" (whole currencies) or "1 250.50 GHS". */
    public static function words(string $amount, string $currency): string
    {
        $whole = in_array($currency, ['XOF', 'XAF'], true);
        $rounded = bcadd(self::num(self::abs($amount)), $whole ? '0.5' : '0.005', self::SCALE);
        [$units, $cents] = explode('.', $rounded) + [1 => '0000'];
        $units = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', ltrim($units, '0') === '' ? '0' : ltrim($units, '0'));
        $text = $whole ? $units : $units.'.'.substr($cents, 0, 2);

        return (self::cmp($amount, '0') < 0 ? '-' : '').$text.' '.($whole ? 'F CFA' : $currency);
    }
}
