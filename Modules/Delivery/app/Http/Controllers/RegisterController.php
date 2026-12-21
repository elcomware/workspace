<?php

namespace Modules\Delivery\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Actions\WriteRegister;
use Modules\Delivery\Models\Project;

final class RegisterController
{
    public function __invoke(Request $request, Organization $organization, Project $project, AccessControl $access, WriteRegister $write): RedirectResponse
    {
        abort_unless($project->organization_id === $organization->id, 404);
        abort_unless($access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        $write->handle($organization, $project, $request->attributes->get('active_membership'), $request->all());

        return back();
    }
}
