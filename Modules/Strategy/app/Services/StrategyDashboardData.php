<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MembershipRoles;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Access\UnitSummary;
use App\Contracts\Catalogue\OfferPortfolio;
use App\Contracts\Catalogue\OfferSummary;
use App\Contracts\Sales\QuotedWork;
use App\Models\Membership;
use App\Models\Organization;

/**
 * Props for the strategy desk. Strategy managers see everything; reporting
 * leads see their own objectives and the commitments linked to them; offer
 * positioning is shared with sales and finance.
 *
 * @phpstan-import-type State from PlanningState
 */
final class StrategyDashboardData
{
    public function __construct(
        private readonly PlanningState $state,
        private readonly AccessControl $access,
        private readonly OrganizationUnits $units,
        private readonly MembershipRoles $roles,
        private readonly OfferPortfolio $offers,
        private readonly QuotedWork $quotes,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        return $this->fromSnapshot(
            $organization,
            $membership,
            $this->state->load($organization->id),
            $this->access->effectivePermissionCodes($membership),
            $this->units->forOrganization($organization->id),
        );
    }

    /**
     * Reuse the same request's raw planning, permissions and unit snapshot.
     *
     * @param  State  $state
     * @param  array<int, string>  $permissions
     * @param  list<UnitSummary>  $unitList
     * @return array<string, mixed>
     */
    public function fromSnapshot(Organization $organization, Membership $membership, array $state, array $permissions, array $unitList): array
    {
        $admin = in_array('strategy.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $money = $admin || $this->access->allowsPermissionCodes($permissions, 'sales.proposals.view') || in_array('finance.manage', $permissions, true);

        $unitNames = [];
        foreach ($unitList as $unit) {
            $unitNames[$unit->id] = $unit->name;
        }
        foreach ($state['goals'] as $i => $goal) {
            $state['goals'][$i]['unit'] = $unitNames[$goal['unitId']] ?? 'Unassigned';
        }

        if (! $admin) {
            $state = $this->visibleTo($state, $membership->id);
        }
        if (! $money) {
            $state['positions'] = [];
            $state['checks'] = [];
        }

        $years = [];
        foreach ($state['plans'] as $plan) {
            $years = [...$years, ...range($plan['start'], $plan['end'])];
        }
        $lines = [];
        if ($money) {
            foreach (array_unique($years) as $year) {
                foreach ($this->quotes->linesForYear($organization->id, $year) as $line) {
                    $lines[] = [
                        'year' => $line->year, 'offer' => $line->offerId, 'value' => $line->value,
                        'quantity' => $line->quantity, 'status' => $line->status === 'accepted' ? 'Accepted' : ucfirst($line->status),
                    ];
                }
            }
        }

        $members = Membership::query()
            ->where('memberships.organization_id', $organization->id)
            ->where('memberships.status', 'active')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->orderBy('users.name')
            ->get(['memberships.id', 'memberships.user_id', 'users.name']);
        $roleTitles = $this->roles->primaryRoleTitles($organization->id, array_values($members->map(fn (Membership $m): int => $m->id)->all()));

        return [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
            'strategy' => $state,
            'members' => $members->map(fn (Membership $m): array => [
                'id' => $m->id,
                'name' => (string) $m->getAttribute('name'),
                'role' => $roleTitles[$m->id] ?? 'Member',
            ])->values()->all(),
            'units' => array_map(static fn (UnitSummary $u): array => ['id' => $u->id, 'name' => $u->name], $unitList),
            'offers' => $money ? array_map(static fn (OfferSummary $o): array => ['id' => $o->id, 'title' => $o->name, 'group' => $o->group], $this->offers->activeOffers($organization->id)) : [],
            'lines' => $lines,
            'choices' => PlanningState::APPROACHES,
            'methods' => PlanningState::METHODS,
            'areas' => PlanningState::AREAS,
            'me' => $membership->id,
            'admin' => $admin,
            'moneyAccess' => $money,
            'today' => now()->toDateString(),
        ];
    }

    /**
     * A reporting lead's view of the stakeholder register: only the
     * commitments (with their groups and readings) linked to their objectives.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function visibleTo(array $state, int $membershipId): array
    {
        /** @var list<array{id: string, owner: int}> $goals */
        $goals = $state['goals'];
        $mine = array_values(array_filter($goals, static fn (array $g): bool => $g['owner'] === $membershipId));
        $ids = array_column($mine, 'id');
        /** @var array{groups: list<array{id: int}>, stakes: list<array{id: string, goalId: string, groupId: int}>, readings: list<array{stakeId: string}>} $book */
        $book = $state['stakeholders'];
        $stakes = array_values(array_filter($book['stakes'], static fn (array $s): bool => in_array($s['goalId'], $ids, true)));
        $stakeIds = array_column($stakes, 'id');
        $groupIds = array_column($stakes, 'groupId');
        $state['stakeholders'] = [
            'groups' => array_values(array_filter($book['groups'], static fn (array $g): bool => in_array($g['id'], $groupIds, true))),
            'stakes' => $stakes,
            'readings' => array_values(array_filter($book['readings'], static fn (array $r): bool => in_array($r['stakeId'], $stakeIds, true))),
        ];

        return $state;
    }
}
