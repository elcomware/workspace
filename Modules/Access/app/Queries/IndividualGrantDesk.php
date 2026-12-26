<?php

namespace Modules\Access\Queries;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\ResourcePermissionCatalog;
use stdClass;

final readonly class IndividualGrantDesk
{
    public function __construct(private ResourcePermissionCatalog $catalog, private AccessContext $access) {}

    /**
     * @param  list<string>  $states
     * @return array<string, mixed>
     */
    public function read(Organization $organization, Membership $actor, string $search, array $states, int $page, int $perPage, ?int $selected, string $sort, string $direction): array
    {
        $now = now();
        $soon = $now->copy()->addDays(30);
        $stateSql = "CASE WHEN g.revoked_at IS NOT NULL THEN 'revoked' WHEN g.starts_at > ? THEN 'scheduled' WHEN g.ends_at IS NOT NULL AND g.ends_at <= ? THEN 'expired' WHEN g.ends_at IS NOT NULL AND g.ends_at <= ? THEN 'expiring' ELSE 'active' END";
        $params = [$now, $now, $soon];
        $base = $this->base($organization->id);
        $summary = (clone $base)->selectRaw("{$stateSql} as state, count(*) as total", $params)->groupBy('state')->pluck('total', 'state');
        $query = (clone $base);
        if ($search !== '') {
            $query->where(fn ($q) => $q->whereLike('u.name', '%'.$search.'%')->orWhereLike('p.code', '%'.$search.'%')->orWhereLike('unit.name', '%'.$search.'%')->orWhereLike('team.name', '%'.$search.'%'));
        }
        if ($states !== []) {
            $query->whereRaw("({$stateSql}) in (".implode(',', array_fill(0, count($states), '?')).')', [...$params, ...$states]);
        }
        $sortColumn = match ($sort) {
            'member' => 'u.name',
            'permission' => 'p.code',
            'starts' => 'g.starts_at',
            'ends' => 'g.ends_at',
            'state' => 'state',
            default => 'g.id',
        };
        $result = $query->select($this->columns())->selectRaw("{$stateSql} as state", $params)->orderBy($sortColumn, $direction === 'asc' ? 'asc' : 'desc')->orderBy('g.id')->paginate($perPage, page: $page);
        $rows = $result->getCollection()->map(fn (stdClass $row): array => $this->row($row))->all();
        $detail = null;
        if ($selected !== null) {
            $record = (clone $base)->where('g.id', $selected)->select($this->columns())->selectRaw("{$stateSql} as state", $params)->first();
            abort_if($record === null, 404);
            $detail = $this->row($record);
            $candidates = $this->catalog->eligibleGrants($record->code);
            $detail['inheritedRoles'] = DB::table('role_assignments as ra')
                ->join('roles as r', fn ($join) => $join->on('r.organization_id', 'ra.organization_id')->on('r.id', 'ra.role_id'))
                ->join('role_permissions as rp', fn ($join) => $join->on('rp.organization_id', 'ra.organization_id')->on('rp.role_id', 'ra.role_id'))
                ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                ->where('ra.organization_id', $organization->id)->where('ra.member_id', $record->member_id)
                ->where('ra.starts', '<=', $now)->where(fn ($q) => $q->whereNull('ra.ends')->orWhere('ra.ends', '>', $now))
                ->where(fn ($q) => $q->whereNull('ra.unit_id')->when(($record->unit_id ?? $record->team_unit_id) !== null, fn ($q) => $q->orWhere('ra.unit_id', $record->unit_id ?? $record->team_unit_id)))
                ->whereIn('p.code', $candidates)->distinct()->orderBy('r.title')->limit(30)->pluck('r.title')->all();
            $subject = Membership::query()->where('organization_id', $organization->id)->whereKey($record->member_id)->first();
            $verified = $subject !== null && $subject->status === 'active' && User::query()->whereKey($subject->user_id)->whereNotNull('email_verified_at')->exists();
            $unitId = $record->unit_id ?? $record->team_unit_id;
            $detail['effectiveWithGrant'] = $verified && $this->access->allowsPermissionCodes($this->access->effectivePermissionCodes($subject, $unitId, $record->team_id), $record->code);
            $detail['effectiveWithoutGrant'] = $verified && $this->access->allowsPermissionCodes($this->access->codesExcludingIndividualGrant($subject, $record->id, $unitId, $record->team_id), $record->code);
            $detail['canRevoke'] = $record->member_id !== $actor->id && $record->revoked_at === null;
        }

        return [
            'stats' => [
                'active' => (int) ($summary['active'] ?? 0) + (int) ($summary['expiring'] ?? 0),
                'expiring' => (int) ($summary['expiring'] ?? 0),
                'scheduled' => (int) ($summary['scheduled'] ?? 0),
                'revoked' => (int) ($summary['revoked'] ?? 0),
            ],
            'facets' => ['state' => ['active', 'expiring', 'scheduled', 'expired', 'revoked']],
            'rows' => $rows, 'selected' => $detail,
            'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage(), 'search' => $search,
            'filters' => ['state' => $states], 'sort' => ['key' => $sort, 'dir' => $direction],
        ];
    }

    private function base(int $organizationId): Builder
    {
        return DB::table('member_permission_grants as g')
            ->join('memberships as m', fn ($join) => $join->on('m.organization_id', 'g.organization_id')->on('m.id', 'g.member_id'))
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'g.organization_id')->on('p.id', 'g.permission_id'))
            ->leftJoin('units as unit', fn ($join) => $join->on('unit.organization_id', 'g.organization_id')->on('unit.id', 'g.unit_id'))
            ->leftJoin('teams as team', fn ($join) => $join->on('team.organization_id', 'g.organization_id')->on('team.id', 'g.team_id'))
            ->join('memberships as gm', fn ($join) => $join->on('gm.organization_id', 'g.organization_id')->on('gm.id', 'g.granted_by'))
            ->join('users as gu', 'gu.id', '=', 'gm.user_id')
            ->leftJoin('memberships as rm', fn ($join) => $join->on('rm.organization_id', 'g.organization_id')->on('rm.id', 'g.revoked_by'))
            ->leftJoin('users as ru', 'ru.id', '=', 'rm.user_id')
            ->where('g.organization_id', $organizationId);
    }

    /** @return list<string> */
    private function columns(): array
    {
        return ['g.id', 'g.member_id', 'g.unit_id', 'g.team_id', 'g.starts_at', 'g.ends_at', 'g.revoked_at', 'g.created_at', 'g.reason', 'g.revocation_reason', 'p.code', 'u.name as member', 'unit.name as unit', 'team.name as team', 'team.unit_id as team_unit_id', 'gu.name as grantor', 'ru.name as revoker'];
    }

    /** @return array<string,mixed> */
    private function row(stdClass $row): array
    {
        return [
            'id' => (int) $row->id, 'memberId' => (int) $row->member_id, 'member' => $row->member, 'code' => $row->code,
            'scope' => $row->team_id !== null ? 'team' : ($row->unit_id !== null ? 'unit' : 'organization'), 'scopeName' => $row->team ?? $row->unit,
            'startsAt' => Carbon::parse($row->starts_at)->toIso8601String(), 'endsAt' => $row->ends_at !== null ? Carbon::parse($row->ends_at)->toIso8601String() : null,
            'reason' => $row->reason, 'grantor' => $row->grantor, 'grantedAt' => Carbon::parse($row->created_at)->toIso8601String(),
            'revokedAt' => $row->revoked_at !== null ? Carbon::parse($row->revoked_at)->toIso8601String() : null,
            'revoker' => $row->revoker, 'revocationReason' => $row->revocation_reason, 'state' => $row->state,
        ];
    }
}
