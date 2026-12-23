<?php

namespace Modules\Delivery\Services\PersonalWork;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarViewer;
use App\Contracts\Calendar\CalendarWindow;
use App\Support\CalendarRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PersonalCalendarSource implements CalendarSource
{
    public function kind(): CalendarKind
    {
        return CalendarKind::Personal;
    }

    public function entries(CalendarViewer $viewer, CalendarWindow $window, ?CalendarCursor $after, int $limit): array
    {
        $rows = DB::table('personal_todo_occurrences')
            ->where('organization_id', $viewer->organizationId)
            ->where('owner_membership_id', $viewer->membershipId)
            ->whereIn('status', ['todo', 'in_progress', 'done']);

        return array_values(CalendarRows::page($rows, 'due_on', 'id', $this->kind(), $window, $after, $limit)
            ->get(['id', 'title', 'due_on', 'timezone', 'start_at', 'end_at', 'version'])
            ->map(fn (object $row): CalendarEntry => new CalendarEntry(
                kind: $this->kind(), id: (int) $row->id, date: substr((string) $row->due_on, 0, 10), title: (string) $row->title,
                timezone: (string) $row->timezone,
                startUtc: $row->start_at === null ? null : Carbon::parse((string) $row->start_at, 'UTC')->utc()->toIso8601String(),
                endUtc: $row->end_at === null ? null : Carbon::parse((string) $row->end_at, 'UTC')->utc()->toIso8601String(),
                occurrenceVersion: (int) $row->version,
            ))->all());
    }
}
