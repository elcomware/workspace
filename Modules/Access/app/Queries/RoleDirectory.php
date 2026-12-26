<?php

namespace Modules\Access\Queries;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Access\Models\Role;
use Modules\Access\Services\ResourcePermissionCatalog;

final class RoleDirectory
{
    public function __construct(private readonly ResourcePermissionCatalog $catalog) {}

    /** @return array<string,mixed> */
    public function forOrganization(Organization $organization, ?int $selectedId, string $search, int $page, bool $canViewAssignments): array
    {
        $org = $organization->id;
        $roles = Role::query()->where('organization_id', $org)
            ->when($search !== '', fn ($query) => $query->where(fn ($filter) => $filter->whereLike('title', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%')))
            ->orderBy('title')->orderBy('id')->paginate(20, ['id', 'code', 'title'], 'page', $page);
        $selected = $selectedId !== null
            ? Role::query()->where('organization_id', $org)->whereKey($selectedId)->firstOrFail(['id', 'code', 'title'])
            : $roles->getCollection()->first();
        $counts = $canViewAssignments
            ? $this->activeAssignments($org)->whereIn('a.role_id', $roles->getCollection()->pluck('id')->push($selected?->id)->filter()->unique()->values())
                ->groupBy('a.role_id')->selectRaw('a.role_id, count(distinct a.member_id) as members')->pluck('members', 'role_id')
            : collect();
        $rows = $roles->getCollection()->map(fn (Role $role): array => [
            'id' => $role->id, 'code' => $role->code, 'title' => $role->title,
            'memberCount' => $canViewAssignments ? (int) ($counts[$role->id] ?? 0) : null,
        ])->values()->all();
        $detail = null;
        $domains = [];
        if ($selected !== null) {
            $direct = DB::table('role_permissions as rp')
                ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                ->where('rp.organization_id', $org)->where('rp.role_id', $selected->id)
                ->orderBy('p.code')->pluck('p.code')->all();
            $matrix = [];
            $legacy = [];
            foreach (DB::table('permissions')->where('organization_id', $org)->orderBy('code')->get(['code', 'description']) as $permission) {
                $code = (string) $permission->code;
                $parts = explode('.', $code);
                $domain = $parts[0];
                $domains[$domain] = $domain;
                $granted = in_array($code, $direct, true);
                $cell = [
                    'code' => $code,
                    'description' => (string) $permission->description,
                    'state' => $granted ? 'granted' : (array_intersect($direct, $this->catalog->eligibleGrants($code)) !== [] ? 'inherited' : 'not_granted'),
                ];
                if ($this->catalog->registeredGrant($code)) {
                    $resource = $parts[0].'.'.$parts[1];
                    $matrix[$resource]['resource'] = $resource;
                    $matrix[$resource]['domain'] = $domain;
                    $matrix[$resource]['operations'][$parts[2]] = $cell;
                } else {
                    $legacy[] = ['domain' => $domain] + $cell;
                }
            }
            $members = $canViewAssignments ? $this->activeAssignments($org)->where('a.role_id', $selected->id)
                ->join('users as u', 'u.id', '=', 'm.user_id')
                ->leftJoin('units as unit', fn ($join) => $join->on('unit.organization_id', 'a.organization_id')->on('unit.id', 'a.unit_id'))
                ->orderBy('u.name')->orderBy('a.id')->limit(50)
                ->get(['a.id', 'u.name', 'unit.name as unit', 'a.starts', 'a.ends'])->all() : [];
            $detail = [
                'id' => $selected->id, 'code' => $selected->code, 'title' => $selected->title,
                'memberCount' => $canViewAssignments ? (int) ($counts[$selected->id] ?? 0) : null,
                'directCodes' => $direct, 'matrix' => array_values($matrix), 'legacy' => $legacy,
                'memberAssignments' => $members,
            ];
        }

        return ['rows' => $rows, 'total' => $roles->total(), 'page' => $roles->currentPage(), 'perPage' => $roles->perPage(), 'search' => $search, 'selected' => $detail, 'domains' => array_values($domains)];
    }

    private function activeAssignments(int $organizationId): Builder
    {
        return DB::table('role_assignments as a')->join('memberships as m', fn ($join) => $join->on('m.organization_id', 'a.organization_id')->on('m.id', 'a.member_id'))
            ->where('a.organization_id', $organizationId)->where('m.status', 'active')
            ->where('a.starts', '<=', now())->where(fn ($query) => $query->whereNull('a.ends')->orWhere('a.ends', '>=', now()));
    }
}
