<?php

namespace App\Support;

use App\Contracts\Access\AccessControl;
use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarPage;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarViewer;
use App\Contracts\Calendar\CalendarWindow;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\Tag;
use InvalidArgumentException;
use LogicException;

final class WorkspaceCalendar
{
    /** @param iterable<CalendarSource> $sources */
    public function __construct(
        private readonly AccessControl $access,
        #[Tag(CalendarSource::TAG)]
        private readonly iterable $sources,
    ) {}

    public function read(User $user, Organization $organization, CalendarWindow $window, ?CalendarCursor $after = null, int $limit = CalendarSource::MAX_BATCH - 1): CalendarPage
    {
        $member = $this->access->activeMembership($user, $organization);
        if ($member === null) {
            throw new AuthorizationException;
        }
        if ($limit < 1 || $limit >= CalendarSource::MAX_BATCH) {
            throw new InvalidArgumentException('Choose at most 100 calendar entries per page.');
        }
        if ($after !== null && ($after->organizationId !== $organization->id || $after->membershipId !== $member->id
            || $after->first !== $window->first || $after->last !== $window->last || $after->id < 1 || ! $window->contains($after->date))) {
            throw new InvalidArgumentException('The calendar page no longer matches this view.');
        }

        $viewer = new CalendarViewer($organization->id, $organization->slug, $member->id, array_values($this->access->effectivePermissionCodes($member)));
        $rows = [];
        $kinds = [];
        foreach ($this->sources as $source) {
            $kind = $source->kind();
            if (isset($kinds[$kind->value])) {
                throw new LogicException('A calendar source must have one owner.');
            }
            $kinds[$kind->value] = true;
            $batch = $source->entries($viewer, $window, $after, $limit + 1);
            if (count($batch) > $limit + 1) {
                throw new LogicException('A calendar source exceeded its read limit.');
            }
            $previous = $after?->order();
            foreach ($batch as $entry) {
                $order = $entry->order();
                if ($entry->kind !== $kind || $entry->id < 1 || ! $window->contains($entry->date) || ($previous !== null && $order <= $previous)) {
                    throw new LogicException('A calendar source returned an invalid entry sequence.');
                }
                $rows[] = $entry;
                $previous = $order;
            }
        }

        usort($rows, static fn (CalendarEntry $a, CalendarEntry $b): int => $a->order() <=> $b->order());
        $page = array_slice($rows, 0, $limit);
        $last = count($rows) > $limit ? $page[$limit - 1] : null;

        return new CalendarPage($page, $last === null ? null : new CalendarCursor(
            $organization->id, $member->id, $window->first, $window->last, $last->date, $last->kind, $last->id,
        ));
    }
}
