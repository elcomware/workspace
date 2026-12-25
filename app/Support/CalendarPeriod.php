<?php

namespace App\Support;

use App\Contracts\Calendar\CalendarWindow;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class CalendarPeriod
{
    public function __construct(public CalendarWindow $window, public ?string $previous, public ?string $next) {}

    public static function resolve(string $anchor, string $view): self
    {
        if (! in_array($view, ['month', 'week', 'agenda', 'day'], true) || $anchor < '1900-01-01' || $anchor > '2100-12-31') {
            throw new InvalidArgumentException('Invalid calendar view.');
        }
        new CalendarWindow($anchor, $anchor);
        $day = new DateTimeImmutable($anchor, new DateTimeZone('UTC'));
        $month = $day->modify('first day of this month');
        $start = match ($view) {
            'month' => $month->modify('monday this week'),'week' => $day->modify('monday this week'),default => $day
        };
        $days = match ($view) {
            'month' => 42,'week' => 7,'day' => 1,default => 14
        };
        $window = new CalendarWindow($start->format('Y-m-d'), $start->modify('+'.($days - 1).' days')->format('Y-m-d'));
        $before = ($view === 'month' ? $month->modify('-1 month') : $day->modify('-'.$days.' days'))->format('Y-m-d');
        $after = ($view === 'month' ? $month->modify('+1 month') : $day->modify('+'.$days.' days'))->format('Y-m-d');

        return new self($window, $before >= '1900-01-01' ? $before : null, $after <= '2100-12-31' ? $after : null);
    }
}
