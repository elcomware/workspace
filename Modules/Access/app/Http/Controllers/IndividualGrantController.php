<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\GrantIndividualPermission;
use Modules\Access\Actions\RevokeIndividualPermission;
use Modules\Access\Queries\IndividualGrantDesk;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\ResourcePermissionCatalog;

final class IndividualGrantController
{
    public function index(Request $request, Organization $organization, IndividualGrantDesk $desk): Response
    {
        Gate::authorize('viewIndividualGrants', $organization);
        $query = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'state' => ['nullable', 'array', 'max:5'], 'state.*' => ['in:active,expiring,scheduled,expired,revoked'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'perPage' => ['nullable', 'integer', 'in:10,20,25,50'], 'grant' => ['nullable', 'integer', 'min:1'], 'sort' => ['nullable', 'in:member,permission,starts,ends,state,id'], 'direction' => ['nullable', 'in:asc,desc']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return Inertia::render('access/individual-grants', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $desk->read($organization, $actor, $query['search'] ?? '', $query['state'] ?? [], (int) ($query['page'] ?? 1), (int) ($query['perPage'] ?? 20), isset($query['grant']) ? (int) $query['grant'] : null, $query['sort'] ?? 'id', $query['direction'] ?? 'desc'),
            'canCreate' => Gate::allows('createIndividualGrant', $organization),
            'canRevoke' => Gate::allows('revokeIndividualGrant', $organization),
        ]);
    }

    public function choices(Request $request, Organization $organization, AccessContext $access, ResourcePermissionCatalog $catalog): JsonResponse
    {
        Gate::authorize('createIndividualGrant', $organization);
        $data = $request->validate(['kind' => ['required', 'in:member,permission,unit,team'], 'search' => ['nullable', 'string', 'max:100'], 'member' => ['nullable', 'integer', 'min:1']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $search = trim($data['search'] ?? '');
        $org = $organization->id;
        $effective = $data['kind'] === 'permission' ? $access->effectivePermissionCodes($actor) : [];
        $rows = match ($data['kind']) {
            'member' => DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.organization_id', $org)->where('m.id', '!=', $actor->id)->where('m.status', 'active')->whereNotNull('u.email_verified_at')->when($search !== '', fn ($q) => $q->whereLike('u.name', '%'.$search.'%'))->orderBy('u.name')->orderBy('m.id')->limit(25)->get(['m.id as value', 'u.name as label']),
            'permission' => DB::table('permissions')->where('organization_id', $org)->whereIn('code', array_values(array_filter($catalog->concreteRequirements(), fn ($code) => array_intersect($catalog->eligibleGrants($code), $effective) !== [])))->when($search !== '', fn ($q) => $q->whereLike('code', '%'.$search.'%'))->orderBy('code')->limit(25)->get(['id as value', 'code as label']),
            'unit' => DB::table('units')->where('organization_id', $org)->when($search !== '', fn ($q) => $q->whereLike('name', '%'.$search.'%'))->orderBy('name')->limit(25)->get(['id as value', 'name as label']),
            'team' => DB::table('teams as t')->join('team_members as tm', fn ($join) => $join->on('tm.organization_id', 't.organization_id')->on('tm.team_id', 't.id'))->where('t.organization_id', $org)->where('tm.member_id', $data['member'] ?? 0)->where('tm.starts', '<', now()->addDay()->toDateString())->where(fn ($q) => $q->whereNull('tm.ends')->orWhere('tm.ends', '>=', now()->toDateString()))->when($search !== '', fn ($q) => $q->whereLike('t.name', '%'.$search.'%'))->distinct()->orderBy('t.name')->limit(25)->get(['t.id as value', 't.name as label']),
            default => abort(422),
        };

        return response()->json(['choices' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Organization $organization, GrantIndividualPermission $action): RedirectResponse
    {
        Gate::authorize('createIndividualGrant', $organization);
        $data = $request->validate(['member_id' => ['required', 'integer', 'min:1'], 'permission_id' => ['required', 'integer', 'min:1'], 'unit_id' => ['nullable', 'integer', 'min:1'], 'team_id' => ['nullable', 'integer', 'min:1'], 'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date'], 'reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $grant = $action->handle($organization, $actor, ['member_id' => (int) $data['member_id'], 'permission_id' => (int) $data['permission_id'], 'unit_id' => isset($data['unit_id']) ? (int) $data['unit_id'] : null, 'team_id' => isset($data['team_id']) ? (int) $data['team_id'] : null, 'starts_at' => $data['starts_at'] ?? null, 'ends_at' => $data['ends_at'] ?? null, 'reason' => $data['reason']]);

        return to_route('access.grants.index', ['organization' => $organization, 'grant' => $grant]);
    }

    public function revoke(Request $request, Organization $organization, int $grant, RevokeIndividualPermission $action): RedirectResponse
    {
        Gate::authorize('revokeIndividualGrant', $organization);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $grant, $data['reason']);

        return to_route('access.grants.index', ['organization' => $organization, 'grant' => $grant]);
    }
}
