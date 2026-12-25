<?php

namespace Modules\Learning\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class LearningSessionTiming
{
    /** @return array{start:string,end:string} */
    public static function resolve(string $day, string $start, string $end, string $timezone): array
    {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $start) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $end) || $start >= $end) {
            throw new InvalidArgumentException('Choose a valid date, time and timezone.');
        }
        $zone = new DateTimeZone($timezone);
        $utc = new DateTimeZone('UTC');
        $from = self::instant($day.' '.$start, $zone, $utc);
        $to = self::instant($day.' '.$end, $zone, $utc);
        if ($from >= $to) {
            throw new InvalidArgumentException('Choose a valid date, time and timezone.');
        }

        return ['start' => $from->format(DATE_ATOM), 'end' => $to->format(DATE_ATOM)];
    }

    private static function instant(string $civil, DateTimeZone $zone, DateTimeZone $utc): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $civil, $utc);
        if ($date === false || $date->format('Y-m-d H:i') !== $civil) {
            throw new InvalidArgumentException('Choose a valid date, time and timezone.');
        }
        $stamp = $date->getTimestamp();
        $transitions = $zone->getTransitions($stamp - 172800, $stamp + 172800);
        $matches = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $offset) {
            $candidate = (new DateTimeImmutable('@'.($stamp - $offset)))->setTimezone($zone);
            if ($candidate->format('Y-m-d H:i') === $civil) {
                $matches[] = $candidate->setTimezone($utc);
            }
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('Choose a time outside the daylight-saving transition.');
        }

        return $matches[0];
    }
}
