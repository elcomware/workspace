<?php

namespace Modules\Learning\Services\Contracts;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarViewer;
use App\Contracts\Calendar\CalendarWindow;
use App\Support\CalendarRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LearningSessionCalendarSource implements CalendarSource
{
    public function kind(): CalendarKind
    {
        return CalendarKind::Learning;
    }

    public function entries(CalendarViewer $viewer, CalendarWindow $window, ?CalendarCursor $after, int $limit): array
    {
        $rows = DB::table('learning_sessions as s')->join('learning_offerings as o', fn ($j) => $j->on('s.organization_id', 'o.organization_id')->on('s.offering_id', 'o.id'))->where('s.organization_id', $viewer->organizationId)->where('s.state', 'scheduled');
        if (! $viewer->can('learning.manage')) {
            $rows->whereIn('s.offering_id', DB::table('learning_facilitators')->where('organization_id', $viewer->organizationId)->where('membership_id', $viewer->membershipId)->where('active', true)->select('offering_id'));
        }

        return array_values(CalendarRows::page($rows, 's.local_day', 's.id', $this->kind(), $window, $after, $limit)->get(['s.id', 's.offering_id', 's.titles', 's.local_day', 's.timezone', 's.starts_at', 's.ends_at', 'o.locale'])->map(function ($row) use ($viewer): CalendarEntry {
            $titles = json_decode($row->titles, true, 512, JSON_THROW_ON_ERROR);

            return new CalendarEntry(kind: $this->kind(), id: (int) $row->id, date: substr((string) $row->local_day, 0, 10), title: $titles[app()->getLocale()] ?? $titles[explode('-', app()->getLocale())[0]] ?? $titles[$row->locale], href: $viewer->url('learning/sessions', ['offering' => (int) $row->offering_id, 'session' => (int) $row->id]), timezone: $row->timezone, startUtc: Carbon::parse($row->starts_at)->utc()->toIso8601String(), endUtc: Carbon::parse($row->ends_at)->utc()->toIso8601String());
        })->all());
    }
}
