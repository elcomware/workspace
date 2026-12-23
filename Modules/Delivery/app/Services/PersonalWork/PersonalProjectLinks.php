<?php

namespace Modules\Delivery\Services\PersonalWork;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PersonalProjectLinks
{
    public function __construct(private readonly AccessControl $access) {}

    /** @param list<int> $ids
     * @return array<int,string>
     */
    public function byIds(Organization $org, Membership $actor, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->eligible($org, $actor)->whereIn('p.id', $ids)->pluck('p.name', 'p.id')->map(fn ($name) => (string) $name)->all();
    }

    /** @return array{items:list<array{id:int,label:string}>,more:bool} */
    public function choices(Organization $org, Membership $actor, string $search, int $page, ?int $selected = null): array
    {
        $query = $this->eligible($org, $actor)
            ->when($selected !== null, fn ($q) => $q->where('p.id', $selected))
            ->when($search !== '', fn ($q) => $q->whereRaw('lower(p.name) like ?', ['%'.mb_strtolower($search).'%']))
            ->orderBy('p.name')->orderBy('p.id')->offset((max(1, $page) - 1) * 25)->limit(26)->get(['p.id', 'p.name as label']);

        return ['items' => array_values($query->take(25)->map(fn ($row) => ['id' => (int) $row->id, 'label' => (string) $row->label])->all()), 'more' => $query->count() > 25];
    }

    private function eligible(Organization $org, Membership $actor): Builder
    {
        $member = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        if ($member?->id !== $actor->id) {
            throw new AuthorizationException;
        }
        $permissions = $this->access->effectivePermissionCodes($member);
        $query = DB::table('projects as p')->where('p.organization_id', $org->id);
        if (! in_array('delivery.manage', $permissions, true) && ! in_array('access.manage', $permissions, true)) {
            $query->where(fn (Builder $q) => $q->where('p.manager_id', $member->id)
                ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('project_members as pm')->whereColumn('pm.organization_id', 'p.organization_id')->whereColumn('pm.project_id', 'p.id')->where('pm.member_id', $member->id))
                ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('tasks as t')->whereColumn('t.organization_id', 'p.organization_id')->whereColumn('t.project_id', 'p.id')->where('t.assignee_id', $member->id)));
        }

        return $query;
    }
}
