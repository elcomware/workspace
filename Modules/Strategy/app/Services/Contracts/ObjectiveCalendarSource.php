<?php

namespace Modules\Strategy\Services\Contracts;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarViewer;
use App\Contracts\Calendar\CalendarWindow;
use App\Support\CalendarRows;
use Illuminate\Support\Facades\DB;

final class ObjectiveCalendarSource implements CalendarSource
{
    public function kind(): CalendarKind
    {
        return CalendarKind::Goal;
    }

    public function entries(CalendarViewer $viewer, CalendarWindow $window, ?CalendarCursor $after, int $limit): array
    {
        // Scope matches StrategyPolicy's direct objective ownership. No
        // contribution ratings, linked evidence, or employee check-ins.
        $rows = DB::table('objectives')
            ->where('organization_id', $viewer->organizationId)
            ->where('owner_id', $viewer->membershipId)
            ->whereNull('archived_at');

        return array_values(CalendarRows::page($rows, 'due_on', 'id', $this->kind(), $window, $after, $limit)
            ->get(['id', 'due_on', 'title'])
            ->map(fn (object $row): CalendarEntry => new CalendarEntry(
                kind: $this->kind(), id: (int) $row->id, date: substr((string) $row->due_on, 0, 10), title: (string) $row->title,
                href: $viewer->url('strategy', ['section' => 'okrs']),
            ))->all());
    }
}
