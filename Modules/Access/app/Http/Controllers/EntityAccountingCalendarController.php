<?php

namespace Modules\Access\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\ConfirmEntityAccountingBaseline;
use Modules\Access\Services\PreviewEntityAccountingTransition;

final class EntityAccountingCalendarController
{
    public function show(Request $request, Organization $organization, int $entity, LegalEntities $entities, PreviewEntityAccountingTransition $preview): JsonResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $legalEntity = $entities->find($organization->id, $entity);
        abort_unless($legalEntity !== null && $legalEntity->status === 'active', 404);
        $request->validate(['start_month' => ['sometimes', 'required', 'integer', 'between:1,12']]);

        return response()->json(
            $preview->state($organization->id, $legalEntity, now()->toDateString(), $request->has('start_month') ? $request->integer('start_month') : null),
            headers: ['Cache-Control' => 'private, no-store'],
        );
    }

    public function confirm(Request $request, Organization $organization, int $entity, ConfirmEntityAccountingBaseline $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'confirmed' => ['required', 'accepted'],
        ]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $entity, $request->string('starts_on')->toString(), $request->string('ends_on')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Accounting year confirmed.')]);

        return redirect()->route('access.calendars.index', ['organization' => $organization->slug]);
    }
}
