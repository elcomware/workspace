<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\CreateRole;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Actions\RevokeRoleAssignment;
use Modules\Access\Actions\SyncRolePermissions;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Queries\RoleDirectory;

final class RoleController
{
    public function index(Request $request, Organization $organization, RoleDirectory $directory): Response
    {
        Gate::authorize('viewRoles', $organization);
        $data = $request->validate(['role' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $canViewAssignments = Gate::allows('viewRoleAssignments', $organization);

        return Inertia::render('access/roles', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $directory->forOrganization($organization, isset($data['role']) ? (int) $data['role'] : null, trim((string) ($data['search'] ?? '')), (int) ($data['page'] ?? 1), $canViewAssignments),
            'canViewAssignments' => $canViewAssignments,
            'canCreateRole' => Gate::allows('createRoles', $organization),
            'canManageLegacyRoles' => Gate::allows('manageRoles', $organization),
        ]);
    }

    public function store(Request $request, Organization $organization, CreateRole $action): RedirectResponse
    {
        Gate::authorize('createRoles', $organization);

        $request->validate([
            'code' => [
                'required',
                'string',
                'max:60',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('roles', 'code')->where('organization_id', $organization->id),
            ],
            'title' => ['required', 'string', 'max:120'],
            'directory' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $role = $action->handle($organization, $actor, [
            'code' => $request->string('code')->toString(),
            'title' => $request->string('title')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role created.')]);

        if ($request->boolean('directory') && Gate::allows('viewRoles', $organization)) {
            return to_route('access.roles.index', ['organization' => $organization, 'role' => $role->id]);
        }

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
