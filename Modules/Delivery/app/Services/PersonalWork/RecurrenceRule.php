<?php

namespace Modules\Delivery\Services\PersonalWork;

use DateTimeImmutable;
use InvalidArgumentException;

/** A civil-date rule. No UTC offset, DST, locale, or mutable date arithmetic. */
final readonly class RecurrenceRule
{
    private DateTimeImmutable $anchorDay;

    private ?DateTimeImmutable $untilDay;

    /** @param list<int> $weekdays ISO Monday = 1, Sunday = 7 */
    public function __construct(
        public string $anchor,
        public string $frequency,
        public int $interval = 1,
        public array $weekdays = [],
        public ?int $monthDay = null,
        public string $monthPolicy = 'skip',
        public ?string $until = null,
        public ?int $count = null,
    ) {
        $this->anchorDay = CivilDate::parse($anchor);
        $this->untilDay = $until === null ? null : CivilDate::parse($until);

        if (! in_array($frequency, ['once', 'daily', 'weekly', 'monthly'], true)
            || $interval < 1 || $interval > ($frequency === 'daily' ? 365 : 30)
            || ($frequency === 'once' && ($interval !== 1 || $until !== null || $count !== null))
            || ($until !== null && $count !== null)
            || ($this->untilDay !== null && $this->untilDay < $this->anchorDay)
            || ($count !== null && ($count < 1 || $count > 10000))
            || ($frequency === 'weekly' ? $weekdays === [] || count($weekdays) > 7
                || count(array_unique($weekdays)) !== count($weekdays)
                || array_diff($weekdays, range(1, 7)) !== [] : $weekdays !== [])
            || ($frequency === 'monthly' ? $monthDay === null || $monthDay < 1 || $monthDay > 31
                || ! in_array($monthPolicy, ['skip', 'last_day'], true) : $monthDay !== null || $monthPolicy !== 'skip')) {
            throw new InvalidArgumentException('Invalid recurrence rule.');
        }
    }

    /**
     * Emit dates within an inclusive, bounded scan window. Resume from the next
     * unexamined local date with the number of valid dates already emitted.
     *
     * @return list<string>
     */
    public function dates(string $from, string $through, int $limit = 100, int $alreadyEmitted = 0): array
    {
        $day = CivilDate::parse($from);
        $end = CivilDate::parse($through);
        if ($day > $end || (int) $day->diff($end)->format('%a') > 366 || $limit < 1 || $limit > 100 || $alreadyEmitted < 0) {
            throw new InvalidArgumentException('Invalid recurrence scan window.');
        }

        $day = max($day, $this->anchorDay);
        if ($this->untilDay !== null) {
            $end = min($end, $this->untilDay);
        }
        $result = [];
        while ($day <= $end && count($result) < $limit && ($this->count === null || $alreadyEmitted + count($result) < $this->count)) {
            if ($this->matches($day)) {
                $result[] = $day->format('Y-m-d');
            }
            $day = $day->modify('+1 day');
        }

        return $result;
    }

    private function matches(DateTimeImmutable $day): bool
    {
        $elapsed = (int) $this->anchorDay->diff($day)->format('%a');

        return match ($this->frequency) {
            'once' => $elapsed === 0,
            'daily' => $elapsed % $this->interval === 0,
            'weekly' => intdiv($elapsed + (int) $this->anchorDay->format('N') - 1, 7) % $this->interval === 0
                && in_array((int) $day->format('N'), $this->weekdays, true),
            'monthly' => $this->monthly($day),
            default => false,
        };
    }

    private function monthly(DateTimeImmutable $day): bool
    {
        $months = ((int) $day->format('Y') - (int) $this->anchorDay->format('Y')) * 12
            + (int) $day->format('n') - (int) $this->anchorDay->format('n');
        $wanted = $this->monthDay ?? 1;
        if ($this->monthPolicy === 'last_day') {
            $wanted = min($wanted, (int) $day->format('t'));
        }

        return $months % $this->interval === 0 && (int) $day->format('j') === $wanted;
    }
}
