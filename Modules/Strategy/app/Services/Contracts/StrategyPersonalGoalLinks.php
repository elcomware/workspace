<?php

namespace Modules\Strategy\Services\Contracts;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\Strategy\PersonalGoalLinks;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class StrategyPersonalGoalLinks implements PersonalGoalLinks
{
    public function __construct(private readonly AccessControl $access, private readonly ReviewScopeDirectory $structure, private readonly ReviewStaffDirectory $staff) {}

    public function byIds(Organization $org, Membership $actor, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $member = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        if ($member?->id !== $actor->id) {
            throw new AuthorizationException;
        }
        $latest = DB::table('contribution_definitions')->where('organization_id', $org->id)
            ->whereIn('contribution_id', $ids)->selectRaw('contribution_id,max(revision) as revision')->groupBy('contribution_id');
        $rows = DB::table('strategic_contributions as c')
            ->join('objectives as o', fn ($join) => $join->on('o.organization_id', 'c.organization_id')->on('o.id', 'c.objective_id'))
            ->joinSub($latest, 'latest', 'latest.contribution_id', '=', 'c.id')
            ->join('contribution_definitions as d', fn ($join) => $join->on('d.organization_id', 'c.organization_id')->on('d.contribution_id', 'c.id')->on('d.revision', 'latest.revision'))
            ->where('c.organization_id', $org->id)->whereIn('c.id', $ids)->whereNull('o.archived_at')->where('d.status', 'validated')
            ->get(['c.id', 'c.scope', 'c.unit_id', 'c.team_id', 'c.employee_id', 'd.title']);
        $owned = [
            'unit' => $this->structure->ledIds($org->id, $member->id, 'unit', array_values(array_map('intval', array_filter($rows->pluck('unit_id')->all())))),
            'team' => $this->structure->ledIds($org->id, $member->id, 'team', array_values(array_map('intval', array_filter($rows->pluck('team_id')->all())))),
            'employee' => $this->staff->employeeIdsForMember($org->id, $member->id, now()->toDateString(), array_values(array_map('intval', array_filter($rows->pluck('employee_id')->all())))),
        ];
        $result = [];
        foreach ($rows as $row) {
            $subject = match ($row->scope) {
                'unit' => $row->unit_id, 'team' => $row->team_id, 'employee' => $row->employee_id, default => null,
            };
            if ($subject !== null && in_array((int) $subject, $owned[$row->scope], true)) {
                $result[(int) $row->id] = (string) $row->title;
            }
        }

        return $result;
    }
}
