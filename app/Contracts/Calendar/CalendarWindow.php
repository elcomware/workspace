<?php

namespace App\Contracts\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class CalendarWindow
{
    public const MAX_DAYS = 42;

    public function __construct(public string $first, public string $last)
    {
        $firstDate = self::date($first);
        $lastDate = self::date($last);
        if ($firstDate > $lastDate || $firstDate->diff($lastDate)->days >= self::MAX_DAYS) {
            throw new InvalidArgumentException('Select between one and 42 calendar days.');
        }
    }

    public function contains(string $date): bool
    {
        self::date($date);

        return $this->first <= $date && $date <= $this->last;
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC')) : false;
        if ($date === false || $date->format('Y-m-d') !== $value || substr($value, 0, 4) === '0000') {
            throw new InvalidArgumentException('Use a valid calendar date.');
        }

        return $date;
    }
}
