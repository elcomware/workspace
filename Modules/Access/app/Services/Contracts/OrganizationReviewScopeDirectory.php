<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\Access\ReviewTeamScope;
use App\Contracts\Access\ReviewUnitScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class OrganizationReviewScopeDirectory implements ReviewScopeDirectory
{
    public function onDate(int $organizationId, string $date): ReviewScopeSnapshot
    {
        $active = DB::table('memberships')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $activeSet = array_fill_keys($active, true);
        $today = $date === now()->toDateString();
        // No dated history of head/lead changes is stored. Never imply it exists.
        $lead = static fn ($id): ?int => $today && $id !== null && isset($activeSet[(int) $id]) ? (int) $id : null;

        $units = [];
        foreach (DB::table('units')->where('organization_id', $organizationId)->orderBy('id')->get(['id', 'name', 'parent_id', 'lead_id']) as $unit) {
            $units[(int) $unit->id] = new ReviewUnitScope((int) $unit->id, $unit->name, $unit->parent_id === null ? null : (int) $unit->parent_id, $lead($unit->lead_id));
        }

        $members = [];
        foreach (DB::table('team_members')
            ->where('organization_id', $organizationId)
            ->where('starts', '<', Carbon::parse($date)->addDay()->toDateString())
            ->where(fn ($query) => $query->whereNull('ends')->orWhere('ends', '>=', $date))
            ->select(['team_id', 'member_id'])->distinct()->orderBy('team_id')->orderBy('member_id')->get() as $row) {
            $members[(int) $row->team_id][] = (int) $row->member_id;
        }

        $teams = [];
        foreach (DB::table('teams')->where('organization_id', $organizationId)->orderBy('id')->get(['id', 'name', 'unit_id', 'lead_id']) as $team) {
            $teams[(int) $team->id] = new ReviewTeamScope((int) $team->id, $team->name, (int) $team->unit_id, $lead($team->lead_id), $members[(int) $team->id] ?? []);
        }

        return new ReviewScopeSnapshot($units, $teams, array_values($active));
    }

    public function leadMembershipId(int $organizationId, string $scope, int $scopeId, string $date): ?int
    {
        $table = match ($scope) {
            'unit' => 'units', 'team' => 'teams', default => null
        };
        if ($table === null || $date !== now()->toDateString()) {
            return null;
        }
        $lead = DB::table($table.' as s')->join('memberships as m', fn ($j) => $j->on('m.organization_id', 's.organization_id')->on('m.id', 's.lead_id'))
            ->join('users as u', 'u.id', '=', 'm.user_id')->where('s.organization_id', $organizationId)->where('s.id', $scopeId)
            ->where('m.status', 'active')->whereNotNull('u.email_verified_at')->value('m.id');

        return $lead === null ? null : (int) $lead;
    }

    public function ledIds(int $organizationId, int $membershipId, string $scope, ?array $candidates = null): array
    {
        $table = match ($scope) {
            'unit' => 'units',
            'team' => 'teams',
            default => null,
        };
        if ($table === null || $candidates === []) {
            return [];
        }

        return array_values(DB::table($table)->where('organization_id', $organizationId)->where('lead_id', $membershipId)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('memberships')->where('organization_id', $organizationId)->where('id', $membershipId)->where('status', 'active'))
            ->when($candidates !== null, fn ($q) => $q->whereIn('id', $candidates ?? []))
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }
}
