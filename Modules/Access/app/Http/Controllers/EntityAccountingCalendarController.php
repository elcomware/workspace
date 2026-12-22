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
use Modules\Access\Queries\EntityAccountingHistory;
use Modules\Access\Services\PreviewEntityAccountingTransition;
use Symfony\Component\HttpFoundation\Response;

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

    public function history(Request $request, Organization $organization, string $entity, LegalEntities $entities, EntityAccountingHistory $history): Response
    {
        Gate::authorize('manageOrganisation', $organization);
        $entityId = filter_var($entity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_unless(is_int($entityId), 404);
        $legalEntity = $entities->find($organization->id, $entityId);
        abort_unless($legalEntity !== null && in_array($legalEntity->status, ['active', 'archived'], true), 404);
        $request->validate([
            'as_of' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000'],
        ]);

        $response = Inertia::render('access/accounting-history', [
            'organization' => $organization->slug,
            'entity' => ['id' => $legalEntity->id, 'name' => $legalEntity->name, 'status' => $legalEntity->status],
            ...$history->forEntity(
                $organization->id, $legalEntity->id,
                $request->has('as_of') ? $request->string('as_of')->toString() : null,
                $request->integer('page', 1),
            ),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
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
