<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\CreateRole;
use Modules\Access\Actions\StaffRoleAssignments;
use Modules\Access\Actions\SyncRolePermissions;
use Modules\Access\Actions\UpdateCanonicalRolePermissions;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Queries\AccessHistory;
use Modules\Access\Queries\RoleAssignmentDirectory;
use Modules\Access\Queries\RoleDirectory;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\RolePermissionAuthority;

final class RoleController
{
    public function index(Request $request, Organization $organization, RoleDirectory $directory, RolePermissionAuthority $authority): Response
    {
        Gate::authorize('viewRoles', $organization);
        $data = $request->validate(['role' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $canViewAssignments = Gate::allows('viewRoleAssignments', $organization);
        $canUpdateRole = Gate::allows('updateRoles', $organization);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return Inertia::render('access/roles', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $directory->forOrganization($organization, isset($data['role']) ? (int) $data['role'] : null, trim((string) ($data['search'] ?? '')), (int) ($data['page'] ?? 1), $canViewAssignments, $actor, $canUpdateRole),
            'canUpdateRole' => $canUpdateRole,
            'editableCodes' => $canUpdateRole ? $authority->delegatableCodes($actor) : [],
            'canViewAssignments' => $canViewAssignments,
            'canViewAudit' => Gate::allows('viewAudit', $organization),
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

    public function updateCanonicalPermissions(Request $request, Organization $organization, int $role, UpdateCanonicalRolePermissions $action): RedirectResponse
    {
        Gate::authorize('updateRoles', $organization);
        $data = $request->validate(['codes' => ['present', 'array', 'max:100'], 'codes.*' => ['string', 'distinct', 'max:100'], 'expected_revision' => ['required', 'string', 'size:64'], 'reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $role, array_values($data['codes']), $data['expected_revision'], $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permissions updated.')]);

        return to_route('access.roles.index', ['organization' => $organization, 'role' => $role]);
    }

    public function syncPermissions(Request $request, Organization $organization, Role $role, SyncRolePermissions $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);
        Gate::authorize('updateRoles', $organization);

        $data = $request->validate([
            'permission_ids' => ['present', 'array', 'max:1000'],
            'permission_ids.*' => ['integer', 'distinct', 'min:1'],
            'expected_revision' => ['required', 'string', 'size:64'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $role, array_values(array_map('intval', $data['permission_ids'])), $data['expected_revision']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Permissions updated.']);

        return back();
    }

    public function assignments(Request $request, Organization $organization, RoleAssignmentDirectory $directory): Response
    {
        Gate::authorize('viewRoleAssignments', $organization);
        $data = $request->validate(['assignment' => ['nullable', 'integer', 'min:1'], 'role' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'scope' => ['nullable', 'in:all,organization,unit,team'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $canRevoke = Gate::allows('revokeRoleAssignments', $organization);

        return Inertia::render('access/role-assignments', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $directory->read($organization, $actor, trim((string) ($data['search'] ?? '')), $data['scope'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['assignment']) ? (int) $data['assignment'] : null, isset($data['role']) ? (int) $data['role'] : null, $canRevoke),
            'canCreate' => Gate::allows('createRoleAssignments', $organization),
            'canRevoke' => $canRevoke,
            'canViewAudit' => Gate::allows('viewAudit', $organization),
        ]);
    }

    public function roleHistory(Request $request, Organization $organization, int $role, AccessHistory $history): JsonResponse
    {
        Gate::authorize('viewRoles', $organization);
        Gate::authorize('viewAudit', $organization);
        Role::query()->where('organization_id', $organization->id)->whereKey($role)->firstOrFail(['id']);
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        return response()->json($history->read($organization, 'role', $role, (int) ($data['page'] ?? 1)))->header('Cache-Control', 'private, no-store');
    }

    public function assignmentHistory(Request $request, Organization $organization, int $assignment, AccessHistory $history): JsonResponse
    {
        Gate::authorize('viewRoleAssignments', $organization);
        Gate::authorize('viewAudit', $organization);
        RoleAssignment::query()->where('organization_id', $organization->id)->whereKey($assignment)->firstOrFail(['id']);
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        return response()->json($history->read($organization, 'role_assignment', $assignment, (int) ($data['page'] ?? 1)))->header('Cache-Control', 'private, no-store');
    }

    public function assignmentChoices(Request $request, Organization $organization, AccessContext $access, RolePermissionAuthority $authority): JsonResponse
    {
        Gate::authorize('createRoleAssignments', $organization);
        $data = $request->validate(['kind' => ['required', 'in:member,role,unit,team'], 'search' => ['nullable', 'string', 'max:100'], 'member' => ['nullable', 'integer', 'min:1']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $org = $organization->id;
        $search = trim($data['search'] ?? '');
        $rows = match ($data['kind']) {
            'member' => DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.organization_id', $org)->where('m.id', '!=', $actor->id)->where('m.status', 'active')->whereNotNull('u.email_verified_at')->when($search !== '', fn ($q) => $q->whereLike('u.name', '%'.$search.'%'))->orderBy('u.name')->orderBy('m.id')->limit(25)->get(['m.id as value', 'u.name as label']),
            'unit' => DB::table('units')->where('organization_id', $org)->when($search !== '', fn ($q) => $q->whereLike('name', '%'.$search.'%'))->orderBy('name')->orderBy('id')->limit(25)->get(['id as value', 'name as label']),
            'team' => DB::table('teams as t')->join('team_members as tm', fn ($q) => $q->on('tm.organization_id', 't.organization_id')->on('tm.team_id', 't.id'))->where('t.organization_id', $org)->where('tm.member_id', $data['member'] ?? 0)->where('tm.starts', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('tm.ends')->orWhere('tm.ends', '>=', now()->toDateString()))->when($search !== '', fn ($q) => $q->whereLike('t.name', '%'.$search.'%'))->distinct()->orderBy('t.name')->orderBy('t.id')->limit(25)->get(['t.id as value', 't.name as label']),
            'role' => $this->assignableRoles($org, $actor, $access, $authority, $search),
            default => abort(422),
        };

        return response()->json(['choices' => $rows])->header('Cache-Control', 'private, no-store');
    }

    /** @return list<array{value:int,label:string}> */
    private function assignableRoles(int $org, Membership $actor, AccessContext $access, RolePermissionAuthority $authority, string $search): array
    {
        $roles = Role::query()->where('organization_id', $org)->where('code', '!=', 'executive_director')->when($search !== '', fn ($q) => $q->where(fn ($filter) => $filter->whereLike('title', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%')))->orderBy('title')->orderBy('id')->limit(100)->get(['id', 'organization_id', 'code', 'title']);
        $permissions = DB::table('role_permissions as rp')->join('permissions as p', fn ($j) => $j->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))->where('rp.organization_id', $org)->whereIn('rp.role_id', $roles->pluck('id'))->get(['rp.role_id', 'p.code'])->groupBy('role_id');
        $actorCodes = $access->effectivePermissionCodes($actor);

        $choices = [];
        foreach ($roles as $role) {
            $codes = array_values($permissions->get($role->id, collect())->pluck('code')->filter(fn ($code): bool => is_string($code))->map(fn ($code): string => (string) $code)->all());
            if ($authority->canAssign($role->code, $codes, $actorCodes)) {
                $choices[] = ['value' => $role->id, 'label' => $role->title];
            }
            if (count($choices) === 25) {
                break;
            }
        }

        return $choices;
    }

    public function assign(Request $request, Organization $organization, StaffRoleAssignments $action): RedirectResponse
    {
        Gate::authorize('createRoleAssignments', $organization);

        $request->validate([
            'member_id' => ['required', 'integer', 'min:1'],
            'role_id' => ['required', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'team_id' => ['nullable', 'integer', 'min:1'],
            'starts' => ['nullable', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->create($organization, $actor, [
            'member_id' => $request->integer('member_id'),
            'role_id' => $request->integer('role_id'),
            'unit_id' => $request->filled('unit_id') ? $request->integer('unit_id') : null,
            'team_id' => $request->filled('team_id') ? $request->integer('team_id') : null,
            'starts' => $request->filled('starts') ? $request->string('starts')->toString() : null,
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role assigned.']);

        return back();
    }

    public function revoke(Request $request, Organization $organization, RoleAssignment $assignment, StaffRoleAssignments $action): RedirectResponse
    {
        Gate::authorize('revokeRoleAssignments', $organization);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->end($organization, $actor, $assignment);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role assignment ended.']);

        return back();
    }
}
