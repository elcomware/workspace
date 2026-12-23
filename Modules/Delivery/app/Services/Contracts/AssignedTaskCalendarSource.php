<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarViewer;
use App\Contracts\Calendar\CalendarWindow;
use App\Support\CalendarRows;
use Illuminate\Support\Facades\DB;

final class AssignedTaskCalendarSource implements CalendarSource
{
    public function kind(): CalendarKind
    {
        return CalendarKind::Delivery;
    }

    public function entries(CalendarViewer $viewer, CalendarWindow $window, ?CalendarCursor $after, int $limit): array
    {
        // Current assignment is itself a permitted project relationship.
        // Broad Delivery rights do not add other people's work to this view.
        $rows = DB::table('tasks as t')
            ->join('projects as p', fn ($join) => $join->on('p.organization_id', 't.organization_id')->on('p.id', 't.project_id'))
            ->where('t.organization_id', $viewer->organizationId)
            ->where('t.assignee_id', $viewer->membershipId);

        return array_values(CalendarRows::page($rows, 't.ends', 't.id', $this->kind(), $window, $after, $limit)
            ->get(['t.id', 't.title', 't.ends', 't.project_id'])
            ->map(fn (object $row): CalendarEntry => new CalendarEntry(
                kind: $this->kind(), id: (int) $row->id, date: substr((string) $row->ends, 0, 10), title: (string) $row->title,
                href: $viewer->url('delivery', ['view' => 'board', 'project' => (int) $row->project_id, 'tab' => 'work', 'task' => (int) $row->id]),
            ))->all());
    }
}
