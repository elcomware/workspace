<?php

namespace Modules\Marketing\Services\Contracts;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarViewer;
use App\Contracts\Calendar\CalendarWindow;
use App\Support\CalendarRows;
use Illuminate\Support\Facades\DB;

final class CampaignLaunchCalendarSource implements CalendarSource
{
    public function kind(): CalendarKind
    {
        return CalendarKind::Marketing;
    }

    public function entries(CalendarViewer $viewer, CalendarWindow $window, ?CalendarCursor $after, int $limit): array
    {
        if (! $viewer->can('marketing.manage')) {
            return [];
        }

        // One authorized launch event, not a duplicate per campaign day.
        // Planned/draft campaigns and finances are never part of this read.
        $rows = DB::table('campaigns')
            ->where('organization_id', $viewer->organizationId)
            ->where('status', 'ready');

        return array_values(CalendarRows::page($rows, 'starts', 'id', $this->kind(), $window, $after, $limit)
            ->get(['id', 'starts', 'name'])
            ->map(fn (object $row): CalendarEntry => new CalendarEntry(
                kind: $this->kind(), id: (int) $row->id, date: substr((string) $row->starts, 0, 10), title: (string) $row->name,
                href: $viewer->url('marketing'),
            ))->all());
    }
}
