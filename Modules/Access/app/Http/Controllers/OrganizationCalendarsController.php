<?php

namespace Modules\Access\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\SetOrganizationReportingYear;
use Modules\Access\Queries\EntityAccountingHistory;
use Modules\Access\Services\EntityAccountingCalendarReadModel;
use Modules\Access\Services\OrganizationReportingCalendar;

final class OrganizationCalendarsController
{
    public function index(Request $request, Organization $organization, LegalEntities $entities, OrganizationReportingCalendar $calendar, EntityAccountingCalendarReadModel $accounting, EntityAccountingHistory $history): Response
    {
        Gate::authorize('manageOrganisation', $organization);
        $request->validate(['archived_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000']]);
        $today = now()->toDateString();
        $reporting = $calendar->state($organization->id, $today);
        $active = $entities->forOrganization($organization->id);
        $byEntity = $accounting->forEntities($organization->id, $active, $today);

        return Inertia::render('access/calendars', [
            'organization' => ['slug' => $organization->slug],
            'today' => $today,
            'nextEffective' => $reporting['current'] === null ? null : CarbonImmutable::parse($reporting['current']['end'])->addDay()->toDateString(),
            'reporting' => $reporting,
            'archivedEntities' => $history->archived($organization->id, $request->integer('archived_page', 1)),
            'entities' => array_map(static fn (LegalEntitySummary $entity): array => [
                'id' => $entity->id, 'name' => $entity->name, 'startMonth' => $entity->fiscalYearStartMonth, 'calendar' => $byEntity[$entity->id],
            ], $active),
        ]);
    }

    public function store(Request $request, Organization $organization, SetOrganizationReportingYear $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $request->validate([
            'start_month' => ['required', 'integer', 'min:1', 'max:12'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9998-12-31'],
        ]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $request->integer('start_month'), $request->string('effective_from')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reporting year saved.')]);

        return redirect()->route('access.calendars.index', ['organization' => $organization->slug]);
    }
}
