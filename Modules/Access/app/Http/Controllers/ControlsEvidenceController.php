<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Organization;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Services\ControlsEvidence;

final class ControlsEvidenceController
{
    public function __invoke(Organization $organization, ControlsEvidence $evidence): Response
    {
        // The policy requires an active, verified tenant membership and an org-wide access.manage grant.
        Gate::authorize('manageOrganisation', $organization);

        $financeAvailable = Route::has('finance.index');
        $jurisdictionAvailable = Route::has('jurisdictions.index');

        return Inertia::render('access/controls', [
            'evidence' => $evidence->forOrganization($organization->id, $financeAvailable, $jurisdictionAvailable),
            'sourceLinks' => [
                'period' => $financeAvailable ? route('finance.index', ['organization' => $organization->slug, 'section' => 'periods'], false) : null,
                'jurisdiction' => $jurisdictionAvailable ? route('jurisdictions.index', ['organization' => $organization->slug], false) : null,
            ],
        ]);
    }
}
