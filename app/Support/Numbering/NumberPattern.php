<?php

namespace App\Support\Numbering;

use Carbon\CarbonImmutable;

/**
 * A reference pattern such as `INV-{YYYY}-{SEQ:5}`: validates it, turns it into a number,
 * and turns it into a matcher that reads the parts back out of an existing reference.
 * Pattern operations are stateless. Validation messages use the current locale.
 */
final class NumberPattern
{
    public const int MAX_LENGTH = 40;

    public const int MAX_PATTERN_LENGTH = 80;

    public const array RESETS = ['never', 'yearly', 'monthly', 'fiscal_year'];

    private const string TOKEN = '/\{(SEQ:\d{1,2}|YYYY|YY|MM|FY|ENTITY|SCOPE)\}/';

    /** Splits a pattern into literal text and tokens. */
    private const string SPLIT = '/(\{[^{}]*\})/';

    /** @return string|null a plain-language reason the pattern cannot be used, or null when it is fine */
    public static function validate(string $pattern, string $reset): ?string
    {
        if (! in_array($reset, self::RESETS, true)) {
            return __('Choose when the numbers start again.');
        }
        if ($pattern === '' || strlen($pattern) > self::MAX_PATTERN_LENGTH) {
            return __('The pattern must be between 1 and :max characters.', ['max' => self::MAX_PATTERN_LENGTH]);
        }

        $parts = preg_split(self::SPLIT, $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $tokens = [];
        foreach ($parts === false ? [] : $parts as $part) {
            if (str_starts_with($part, '{')) {
                if (preg_match(self::TOKEN, $part) !== 1) {
                    return __(':part is not a known part.', ['part' => $part]);
                }
                $tokens[] = trim($part, '{}');
            } elseif (preg_match('/^[A-Za-z0-9\-\/._]+$/', $part) !== 1) {
                return __('Use only letters, digits and the signs - / . _ between the parts.');
            }
        }

        $sequences = array_values(array_filter($tokens, static fn (string $t): bool => str_starts_with($t, 'SEQ:')));
        if (count($sequences) !== 1) {
            return __('The pattern needs the Number part exactly once.');
        }
        $digits = (int) substr($sequences[0], 4);
        if ($digits < 1 || $digits > 8) {
            return __('The number can have between 1 and 8 digits.');
        }

        $hasYear = in_array('YYYY', $tokens, true) || in_array('YY', $tokens, true);
        if ($reset === 'yearly' && ! $hasYear) {
            return __('Numbers that start again every year must show the year, or two years would share the same number.');
        }
        if ($reset === 'monthly' && ! ($hasYear && in_array('MM', $tokens, true))) {
            return __('Numbers that start again every month must show the year and the month.');
        }
        if ($reset === 'fiscal_year' && ! in_array('FY', $tokens, true)) {
            return __('Numbers that start again every fiscal year must show the fiscal year.');
        }

        $longest = self::expand($pattern, (int) str_repeat('9', $digits), CarbonImmutable::parse('2026-12-31'), 2026, 'ABCDEFGH', 'ABCDEF');
        if (strlen($longest) > self::MAX_LENGTH) {
            return __('The finished number would be longer than :max characters.', ['max' => self::MAX_LENGTH]);
        }

        return null;
    }

    public static function expand(string $pattern, int $sequence, CarbonImmutable $date, int $fiscalYear, string $entityCode, string $scope): string
    {
        return (string) preg_replace_callback(self::TOKEN, static function (array $m) use ($sequence, $date, $fiscalYear, $entityCode, $scope): string {
            $token = $m[1];
            if (str_starts_with($token, 'SEQ:')) {
                return str_pad((string) $sequence, (int) substr($token, 4), '0', STR_PAD_LEFT);
            }

            return match ($token) {
                'YYYY' => $date->format('Y'),
                'YY' => $date->format('y'),
                'MM' => $date->format('m'),
                'FY' => (string) $fiscalYear,
                'ENTITY' => $entityCode,
                default => $scope,
            };
        }, $pattern);
    }

    public static function usesScope(string $pattern): bool
    {
        return str_contains($pattern, '{SCOPE}');
    }

    public static function usesEntity(string $pattern): bool
    {
        return str_contains($pattern, '{ENTITY}') || str_contains($pattern, '{FY}');
    }

    public static function needsFiscalCalendar(string $pattern, string $reset): bool
    {
        return $reset === 'fiscal_year' || str_contains($pattern, '{FY}');
    }

    /** The key a counter is stored under for this date: `all`, `2026`, `2026-12` or `FY2026`. */
    public static function periodKey(string $reset, CarbonImmutable $date, int $fiscalYear): string
    {
        return match ($reset) {
            'yearly' => $date->format('Y'),
            'monthly' => $date->format('Y-m'),
            'fiscal_year' => 'FY'.$fiscalYear,
            default => 'all',
        };
    }

    /** The fiscal year a date falls in: the calendar year in which that fiscal year starts. */
    public static function fiscalYear(CarbonImmutable $date, int $startMonth): int
    {
        $year = (int) $date->format('Y');

        return $startMonth > 1 && (int) $date->format('n') < $startMonth ? $year - 1 : $year;
    }

    /**
     * Reads an existing reference back into its counter parts.
     *
     * @return array{sequence: int, period: string, scope: string}|null null when the reference does not follow the pattern
     */
    public static function parse(string $pattern, string $reset, string $reference): ?array
    {
        $names = [];
        $regex = '';
        $parts = preg_split(self::SPLIT, $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($parts === false ? [] : $parts as $part) {
            if (! str_starts_with($part, '{')) {
                $regex .= preg_quote($part, '/');

                continue;
            }
            $token = trim($part, '{}');
            if (str_starts_with($token, 'SEQ:')) {
                $names[] = 'seq';
                $regex .= '(\d+)';
            } elseif ($token === 'YYYY' || $token === 'FY') {
                $names[] = $token;
                $regex .= '(\d{4})';
            } elseif ($token === 'YY' || $token === 'MM') {
                $names[] = $token;
                $regex .= '(\d{2})';
            } else {
                $names[] = $token;
                $regex .= '([A-Za-z0-9]+)';
            }
        }

        if (preg_match('/^'.$regex.'$/', $reference, $found) !== 1) {
            return null;
        }

        $values = [];
        foreach ($names as $i => $name) {
            $values[$name] = $found[$i + 1];
        }

        $year = $values['YYYY'] ?? (isset($values['YY']) ? '20'.$values['YY'] : null);
        $period = match ($reset) {
            'yearly' => $year,
            'monthly' => $year !== null && isset($values['MM']) ? $year.'-'.$values['MM'] : null,
            'fiscal_year' => isset($values['FY']) ? 'FY'.$values['FY'] : null,
            default => 'all',
        };
        if ($period === null) {
            return null;
        }

        return ['sequence' => (int) $values['seq'], 'period' => $period, 'scope' => $values['SCOPE'] ?? ''];
    }
}
