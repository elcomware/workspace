<?php

namespace App\Contracts\Calendar;

/** Each enabled module owns the scope and date semantics for its own rows. */
interface CalendarSource
{
    public const MAX_BATCH = 101;

    public const TAG = 'workspace.calendar.sources';

    public function kind(): CalendarKind;

    /** @return list<CalendarEntry> Strictly after the cursor, ordered, and at most $limit. */
    public function entries(CalendarViewer $viewer, CalendarWindow $window, ?CalendarCursor $after, int $limit): array;
}
