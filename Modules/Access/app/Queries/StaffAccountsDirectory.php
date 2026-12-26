<?php

namespace Modules\Access\Queries;

use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Staff memberships only; client entitlements and account-wide credentials are separate. */
final class StaffAccountsDirectory
{
    /** @return array<string,mixed> */
    public function read(Organization $organization, string $search, string $status, int $page, ?int $member, bool $canRoles, bool $canGrants): array
    {
        $org = $organization->id;
        $stats = DB::table('memberships')->where('organization_id', $org)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $base = DB::table('memberships as m')->where('m.organization_id', $org)
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('member_profiles as profile', fn ($join) => $join->on('profile.organization_id', 'm.organization_id')->on('profile.member_id', 'm.id'))
            ->select(['m.id', 'm.status', 'm.created_at', 'u.email', 'u.email_verified_at'])->selectRaw("coalesce(nullif(profile.display_name, ''), u.name) as name");
        $list = (clone $base)->when($status !== 'all', fn ($q) => $q->where('m.status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($f) => $f->whereLike('u.name', '%'.$search.'%')->orWhereLike('profile.display_name', '%'.$search.'%')->orWhereLike('u.email', '%'.$search.'%')))
            ->orderBy('name')->orderBy('m.id')->paginate(20, page: $page);
        $selected = $member === null ? $list->getCollection()->first() : (clone $base)->where('m.id', $member)->first();
        abort_if($member !== null && $selected === null, 404);
        $detail = $selected ? $this->row($selected) : null;
        if ($detail !== null) {
            $detail['teams'] = DB::table('team_members as tm')->where('tm.organization_id', $org)->where('tm.member_id', $detail['id'])
                ->join('teams as team', fn ($j) => $j->on('team.organization_id', 'tm.organization_id')->on('team.id', 'tm.team_id'))
                ->leftJoin('units as unit', fn ($j) => $j->on('unit.organization_id', 'team.organization_id')->on('unit.id', 'team.unit_id'))
                ->where('tm.starts', '<', now()->addDay()->toDateString())->where(fn ($q) => $q->whereNull('tm.ends')->orWhere('tm.ends', '>=', now()->toDateString()))
                ->orderBy('team.name')->orderBy('tm.id')->limit(20)->get(['tm.id', 'team.name', 'unit.name as unit'])->all();
            $detail['roleAssignments'] = $canRoles ? $this->roles($org, $detail['id']) : null;
            $detail['individualGrants'] = $canGrants ? $this->grants($org, $detail['id']) : null;
        }

        return ['stats' => ['active' => (int) ($stats['active'] ?? 0), 'invited' => (int) ($stats['invited'] ?? 0), 'suspended' => (int) ($stats['suspended'] ?? 0)], 'rows' => $list->getCollection()->map(fn (stdClass $row): array => $this->row($row))->all(), 'selected' => $detail, 'total' => $list->total(), 'page' => $list->currentPage(), 'perPage' => $list->perPage(), 'search' => $search, 'status' => $status];
    }

    /** @return array<string,mixed> */
    private function row(stdClass $row): array
    {
        return ['id' => (int) $row->id, 'name' => $row->name, 'email' => $row->email, 'status' => $row->status, 'joined' => Carbon::parse($row->created_at)->toIso8601String(), 'emailVerified' => $row->email_verified_at !== null];
    }

    /** @return list<array<string,mixed>> */
    private function roles(int $org, int $member): array
    {
        return array_values(DB::table('role_assignments as a')->where('a.organization_id', $org)->where('a.member_id', $member)
            ->join('roles as r', fn ($j) => $j->on('r.organization_id', 'a.organization_id')->on('r.id', 'a.role_id'))
            ->leftJoin('units as unit', fn ($j) => $j->on('unit.organization_id', 'a.organization_id')->on('unit.id', 'a.unit_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 'a.organization_id')->on('team.id', 'a.team_id'))
            ->orderByDesc('a.id')->limit(20)->get(['a.id', 'a.unit_id', 'a.team_id', 'a.starts', 'a.ends', 'r.title as role', 'unit.name as unit', 'team.name as team'])
            ->map(fn (stdClass $row): array => ['id' => (int) $row->id, 'role' => $row->role, 'scope' => $row->team_id !== null ? 'team' : ($row->unit_id !== null ? 'unit' : 'organization'), 'scopeName' => $row->team ?? $row->unit, 'starts' => Carbon::parse($row->starts)->toIso8601String(), 'ends' => $row->ends !== null ? Carbon::parse($row->ends)->toIso8601String() : null])->all());
    }

    /** @return list<array<string,mixed>> */
    private function grants(int $org, int $member): array
    {
        return array_values(DB::table('member_permission_grants as g')->where('g.organization_id', $org)->where('g.member_id', $member)
            ->join('permissions as p', fn ($j) => $j->on('p.organization_id', 'g.organization_id')->on('p.id', 'g.permission_id'))
            ->leftJoin('units as unit', fn ($j) => $j->on('unit.organization_id', 'g.organization_id')->on('unit.id', 'g.unit_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 'g.organization_id')->on('team.id', 'g.team_id'))
            ->orderByDesc('g.id')->limit(20)->get(['g.id', 'g.unit_id', 'g.team_id', 'g.starts_at as starts', 'g.ends_at as ends', 'g.revoked_at', 'p.code', 'unit.name as unit', 'team.name as team'])
            ->map(fn (stdClass $row): array => ['id' => (int) $row->id, 'code' => $row->code, 'scope' => $row->team_id !== null ? 'team' : ($row->unit_id !== null ? 'unit' : 'organization'), 'scopeName' => $row->team ?? $row->unit, 'starts' => Carbon::parse($row->starts)->toIso8601String(), 'ends' => $row->ends !== null ? Carbon::parse($row->ends)->toIso8601String() : null, 'revoked' => $row->revoked_at !== null])->all());
    }
}
