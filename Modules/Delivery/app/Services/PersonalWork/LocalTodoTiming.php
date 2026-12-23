<?php

namespace Modules\Delivery\Services\PersonalWork;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class LocalTodoTiming
{
    /** @return array{start_at:?string,end_at:?string,adjusted:bool} */
    public static function resolve(string $day, string $timezone, ?string $start, ?string $end): array
    {
        $utc = new DateTimeZone('UTC');
        $date = CivilDate::parse($day);
        if (! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new InvalidArgumentException('Invalid date or timezone.');
        }
        if ($start === null && $end === null) {
            return ['start_at' => null, 'end_at' => null, 'adjusted' => false];
        }
        if ($start === null || $end === null
            || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $start)
            || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $end) || $start >= $end) {
            throw new InvalidArgumentException('Choose a start and later end on the same date.');
        }

        $zone = new DateTimeZone($timezone);
        $startCivil = $date->getTimestamp() + self::seconds($start);
        $endCivil = $date->getTimestamp() + self::seconds($end);
        $transitions = $zone->getTransitions($startCivil - 172800, $endCivil + 172800);

        // A nonexistent wall-clock endpoint shifts the entire slot by that gap.
        $priorOffset = null;
        $shift = 0;
        foreach ($transitions as $transition) {
            $offset = $transition['offset'];
            if ($priorOffset !== null && $offset > $priorOffset) {
                $gapStart = $transition['ts'] + $priorOffset;
                $gapEnd = $transition['ts'] + $offset;
                if (($startCivil >= $gapStart && $startCivil < $gapEnd) || ($endCivil >= $gapStart && $endCivil < $gapEnd)) {
                    $shift = $offset - $priorOffset;
                    break;
                }
            }
            $priorOffset = $offset;
        }

        $startCandidates = self::candidates($startCivil + $shift, $zone, $transitions);
        $endCandidates = self::candidates($endCivil + $shift, $zone, $transitions);
        if ($startCandidates === [] || $endCandidates === [] || $startCandidates[0] >= $endCandidates[0]) {
            throw new InvalidArgumentException('Cannot resolve the local time slot.');
        }

        return [
            'start_at' => (new DateTimeImmutable('@'.$startCandidates[0]))->setTimezone($utc)->format(DATE_ATOM),
            'end_at' => (new DateTimeImmutable('@'.$endCandidates[0]))->setTimezone($utc)->format(DATE_ATOM),
            'adjusted' => $shift !== 0 || count($startCandidates) > 1 || count($endCandidates) > 1,
        ];
    }

    private static function seconds(string $time): int
    {
        return (int) substr($time, 0, 2) * 3600 + (int) substr($time, 3, 2) * 60;
    }

    /** @param list<array{ts:int,time:string,offset:int,isdst:bool,abbr:string}> $transitions
     * @return list<int>
     */
    private static function candidates(int $civil, DateTimeZone $zone, array $transitions): array
    {
        $valid = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $offset) {
            $instant = $civil - $offset;
            if ($zone->getOffset(new DateTimeImmutable('@'.$instant)) === $offset) {
                $valid[] = $instant;
            }
        }
        sort($valid, SORT_NUMERIC);

        return $valid;
    }
}
