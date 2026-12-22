<?php

namespace Modules\Access\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\ManageGovernanceReview;
use Modules\Access\Queries\GovernanceReviewCalendar;

final class GovernanceReviewCalendarController
{
    public function index(Request $request, Organization $organization, LegalEntities $entities, GovernanceReviewCalendar $calendar): Response
    {
        Gate::authorize('manageOrganisation', $organization);
        $request->validate(['entity' => ['nullable', 'integer', 'min:1'], 'item' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'], 'history_page' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100']]);
        $selected = $request->filled('entity') ? $entities->find($organization->id, $request->integer('entity')) : $entities->primary($organization->id);
        abort_if($request->filled('entity') && $selected === null, 404);
        $data = $selected === null ? ['items' => null, 'history' => [], 'historyTotal' => 0, 'historyPage' => 1, 'selectedItem' => null, 'today' => today()->toDateString()] : $calendar->forEntity($organization->id, $selected->id, today()->toDateString(), max(1, $request->integer('page', 1)), $request->filled('item') ? $request->integer('item') : null, max(1, $request->integer('history_page', 1)), $request->string('search')->toString());

        return Inertia::render('access/review-calendar', $data + [
            'organization' => $organization->slug,
            'search' => $request->string('search')->toString(),
            'entities' => array_map(static fn ($entity): array => ['id' => $entity->id, 'name' => $entity->name, 'status' => $entity->status], $entities->forOrganization($organization->id)),
            'entity' => $selected === null ? null : ['id' => $selected->id, 'name' => $selected->name, 'status' => $selected->status],
        ]);
    }

    public function create(Request $request, Organization $organization, ManageGovernanceReview $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $this->validateDates($request, ['title' => ['required', 'string', 'max:120', 'regex:/\\S/']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->create($organization, $actor, $request->integer('entity'), $request->string('title')->toString(), $request->string('effective_on')->toString(), $request->string('due_on')->toString(), $request->filled('source_reference') ? $request->string('source_reference')->toString() : null);

        return back();
    }

    public function reschedule(Request $request, Organization $organization, int $item, ManageGovernanceReview $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $this->validateDates($request, ['base_revision_id' => ['required', 'integer', 'min:1'], 'base_withdrawn' => ['sometimes', 'boolean']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->reschedule($organization, $actor, $request->integer('entity'), $item, $request->integer('base_revision_id'), $request->string('effective_on')->toString(), $request->string('due_on')->toString(), $request->filled('source_reference') ? $request->string('source_reference')->toString() : null, $request->boolean('base_withdrawn'));

        return back();
    }

    public function withdraw(Request $request, Organization $organization, int $item, ManageGovernanceReview $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $request->validate(['entity' => ['required', 'integer', 'min:1'], 'revision_id' => ['required', 'integer', 'min:1']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->withdraw($organization, $actor, $request->integer('entity'), $item, $request->integer('revision_id'));

        return back();
    }

    public function complete(Request $request, Organization $organization, int $item, ManageGovernanceReview $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $request->validate(['entity' => ['required', 'integer', 'min:1'], 'revision_id' => ['required', 'integer', 'min:1']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->complete($organization, $actor, $request->integer('entity'), $item, $request->integer('revision_id'));

        return back();
    }

    /** @param array<string,list<string>> $extra */
    private function validateDates(Request $request, array $extra): void
    {
        $request->validate($extra + ['entity' => ['required', 'integer', 'min:1'], 'effective_on' => ['required', 'date_format:Y-m-d'], 'due_on' => ['required', 'date_format:Y-m-d'], 'source_reference' => ['nullable', 'string', 'max:320']]);
    }
}
