<?php

namespace Modules\Operations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Operations\Queries\ProcurementProcessHealth;

final class ProcessHealthController
{
    public function __invoke(Request $request, Organization $organization, AccessControl $access, ProcurementProcessHealth $query): Response
    {
        abort_unless($access->hasPermission($request->user(), $organization, 'operations.manage'), 403);

        return Inertia::render('operations/process-health', [
            'procurementUrl' => route('operations.index', ['organization' => $organization->slug], false),
            'health' => $query->forOrganization($organization->id),
        ]);
    }
}
