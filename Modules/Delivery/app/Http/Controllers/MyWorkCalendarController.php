<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Calendar\CalendarEntry;
use App\Contracts\Calendar\CalendarKind;
use App\Models\Organization;
use App\Models\User;
use App\Support\CalendarPageToken;
use App\Support\CalendarPeriod;
use App\Support\WorkspaceCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

final class MyWorkCalendarController
{
    public function __invoke(Request $request, Organization $organization, AccessControl $access, WorkspaceCalendar $calendar, CalendarPageToken $tokens): Response
    {
        /** @var User $user */
        $user = $request->user();
        $member = $access->activeMembership($user, $organization);
        abort_if($member === null, 404);
        $today = now($user->timezone)->toDateString();
        $anchor = $request->query->all()['anchor'] ?? $today;
        $view = $request->query->all()['view'] ?? 'month';
        $token = $request->query->all()['cursor'] ?? null;
        try {
            if (! is_string($anchor) || ! is_string($view) || ! in_array($view, ['month', 'week', 'agenda', 'day'], true)
                || ($token !== null && (! is_string($token) || strlen($token) > 2048))) {
                throw new InvalidArgumentException;
            }
            $period = CalendarPeriod::resolve($anchor, $view);
            $window = $period->window;
            $cursor = $token === null ? null : $tokens->decode($token, $user->id, $organization->id, $member->id, $window, $view, $anchor);
            $result = $calendar->read($user, $organization, $window, $cursor);
        } catch (InvalidArgumentException) {
            return response(__('Invalid calendar view. Return to My work to choose a new date.'), 422, [
                'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer',
            ]);
        }

        $response = Inertia::render('my-work-calendar', [
            'organization' => ['name' => $organization->name, 'slug' => $organization->slug],
            'today' => $today, 'anchor' => $anchor, 'view' => $view,
            'first' => $window->first, 'last' => $window->last,
            'previous' => $period->previous,
            'next' => $period->next,
            'entries' => array_map(self::entry(...), $result->entries),
            'googleCalendarAvailable' => Route::has(['integrations.connections.google-calendar.status', 'integrations.connections.google-calendar.connect', 'integrations.connections.google-calendar.disconnect', 'integrations.connections.google-calendar.provision', 'integrations.connections.google-calendar.occurrences.status', 'integrations.connections.google-calendar.occurrences.share']),
            'paged' => $cursor !== null,
            'nextPageToken' => $result->next === null ? null : $tokens->encode($result->next, $user->id, $view, $anchor),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /** @return array<string, int|string|null> */
    private static function entry(CalendarEntry $entry): array
    {
        $href = $entry->href;

        return [
            'key' => $entry->kind->value.'-'.$entry->id, 'kind' => $entry->kind->value,
            'date' => $entry->date, 'title' => $entry->title,
            'href' => $href !== null && preg_match('~^/(?!/)[^\\\\\x00-\x20]*$~D', $href) === 1 ? $href : null,
            'timezone' => $entry->timezone, 'startUtc' => $entry->startUtc, 'endUtc' => $entry->endUtc,
            'occurrenceId' => $entry->kind === CalendarKind::Personal && $entry->occurrenceVersion !== null ? $entry->id : null,
            'occurrenceVersion' => $entry->kind === CalendarKind::Personal ? $entry->occurrenceVersion : null,
        ];
    }
}
