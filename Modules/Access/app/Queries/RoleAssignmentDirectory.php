<?php

namespace Modules\Access\Queries;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\RolePermissionAuthority;
use stdClass;

final readonly class RoleAssignmentDirectory
{
    public function __construct(private AccessContext $access, private RolePermissionAuthority $authority) {}

    /** @return array<string,mixed> */
    public function read(Organization $organization, Membership $actor, string $search, string $scope, int $page, ?int $selected, ?int $role, bool $canRevoke): array
    {
        $org = $organization->id;
        $base = DB::table('role_assignments as a')->where('a.organization_id', $org)
            ->join('roles as r', fn ($j) => $j->on('r.organization_id', 'a.organization_id')->on('r.id', 'a.role_id'))
            ->join('memberships as m', fn ($j) => $j->on('m.organization_id', 'a.organization_id')->on('m.id', 'a.member_id'))
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('units as unit', fn ($j) => $j->on('unit.organization_id', 'a.organization_id')->on('unit.id', 'a.unit_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 'a.organization_id')->on('team.id', 'a.team_id'))
            ->select(['a.id', 'a.member_id', 'a.role_id', 'a.unit_id', 'a.team_id', 'a.starts', 'a.ends', 'm.status as member_status', 'u.name as member', 'r.title as role', 'r.code as role_code', 'unit.name as unit', 'team.name as team'])
            ->selectRaw('exists (select 1 from team_members tm where tm.organization_id = a.organization_id and tm.team_id = a.team_id and tm.member_id = a.member_id and tm.starts < ? and (tm.ends is null or tm.ends >= ?)) as current_team', [now()->addDay()->toDateString(), now()->toDateString()]);
        $query = (clone $base)->when($search !== '', fn ($q) => $q->where(fn ($filter) => $filter->whereLike('u.name', '%'.$search.'%')->orWhereLike('r.title', '%'.$search.'%')->orWhereLike('unit.name', '%'.$search.'%')->orWhereLike('team.name', '%'.$search.'%')))
            ->when($role !== null, fn ($q) => $q->where('a.role_id', $role))
            ->when($scope !== 'all', fn (Builder $q) => match ($scope) {
                'unit' => $q->whereNotNull('a.unit_id'),
                'team' => $q->whereNotNull('a.team_id'),
                default => $q->whereNull('a.unit_id')->whereNull('a.team_id'),
            });
        $result = $query->orderByDesc('a.id')->paginate(20, page: $page);
        $detail = $selected !== null ? (clone $base)->where('a.id', $selected)->first() : $result->getCollection()->first();
        abort_if($selected !== null && $detail === null, 404);
        $selection = $detail !== null ? $this->row($detail) : null;
        if ($selection !== null) {
            $codes = array_values(DB::table('role_permissions as rp')->join('permissions as p', fn ($j) => $j->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                ->where('rp.organization_id', $org)->where('rp.role_id', $detail->role_id)->pluck('p.code')->map(fn ($code): string => (string) $code)->all());
            $selection['canEnd'] = $canRevoke && (int) $detail->member_id !== $actor->id && ($detail->ends === null || Carbon::parse($detail->ends)->gt(now()))
                && $this->authority->canAssign($detail->role_code, $codes, $this->access->effectivePermissionCodes($actor));
        }

        return ['rows' => $result->getCollection()->map(fn (stdClass $row): array => $this->row($row))->all(), 'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage(), 'search' => $search, 'scope' => $scope, 'roleId' => $role, 'selected' => $selection];
    }

    /** @return array<string,mixed> */
    private function row(stdClass $row): array
    {
        $starts = Carbon::parse($row->starts);
        $ends = $row->ends !== null ? Carbon::parse($row->ends) : null;
        $state = match (true) {
            $ends !== null && $ends->lte(now()) => 'ended',
            $starts->gt(now()) => 'scheduled',
            $row->member_status !== 'active' || ($row->team_id !== null && ! (bool) $row->current_team) => 'inactive',
            default => 'active',
        };

        return ['id' => (int) $row->id, 'member' => $row->member, 'role' => $row->role, 'scope' => $row->team_id !== null ? 'team' : ($row->unit_id !== null ? 'unit' : 'organization'), 'scopeName' => $row->team ?? $row->unit, 'starts' => $starts->toIso8601String(), 'ends' => $ends?->toIso8601String(), 'state' => $state];
    }
}
