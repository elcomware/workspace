<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Access\Actions\CreateRole;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Actions\RevokeRoleAssignment;
use Modules\Access\Actions\SyncRolePermissions;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;

final class RoleController
{
    public function store(Request $request, Organization $organization, CreateRole $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);

        $request->validate([
            'code' => [
                'required',
                'string',
                'max:60',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('roles', 'code')->where('organization_id', $organization->id),
            ],
            'title' => ['required', 'string', 'max:120'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'code' => $request->string('code')->toString(),
            'title' => $request->string('title')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role created.']);

        return back();
    }

    public function syncPermissions(Request $request, Organization $organization, Role $role, SyncRolePermissions $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);

        $data = $request->validate([
            'permission_ids' => ['present', 'array'],
            'permission_ids.*' => ['integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $role, array_map('intval', $data['permission_ids']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Permissions updated.']);

        return back();
    }

    public function assign(Request $request, Organization $organization, GrantRoleAssignment $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);

        $request->validate([
            'member_id' => ['required', 'integer', 'min:1'],
            'role_id' => ['required', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'starts' => ['nullable', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'member_id' => $request->integer('member_id'),
            'role_id' => $request->integer('role_id'),
            'unit_id' => $request->filled('unit_id') ? $request->integer('unit_id') : null,
            'starts' => $request->filled('starts') ? $request->string('starts')->toString() : null,
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role assigned.']);

        return back();
    }

    public function revoke(Request $request, Organization $organization, RoleAssignment $assignment, RevokeRoleAssignment $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $assignment);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role assignment ended.']);

        return back();
    }
}
