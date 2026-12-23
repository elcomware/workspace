<?php

namespace App\Contracts\Calendar;

final readonly class CalendarPage
{
    /** @param list<CalendarEntry> $entries */
    public function __construct(public array $entries, public ?CalendarCursor $next) {}
}
