<?php

namespace Modules\Strategy\Policies;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Objective;

/**
 * Central authorisation policy for Direction / Strategy writes.
 * Strategy managers (strategy.manage or access.manage) control everything;
 * record owners may check in on their own key results, record readings on
 * their own KPIs, and update progress on their own initiatives.
 */
final class StrategyPolicy
{
    public function __construct(private readonly AccessControl $access) {}

    public function manage(User $user, Organization $organization): bool
    {
        return $this->access->hasPermission($user, $organization, 'strategy.manage')
            || $this->access->hasPermission($user, $organization, 'access.manage');
    }

    public function updateObjective(User $user, Organization $organization, Membership $actor, Objective $objective): bool
    {
        return $objective->organization_id === $organization->id
            && ($this->manage($user, $organization) || (int) $objective->owner_id === (int) $actor->id);
    }

    public function recordCheckin(User $user, Organization $organization, Membership $actor, KeyResult $kr): bool
    {
        if ($kr->organization_id !== $organization->id) {
            return false;
        }
        if ($this->manage($user, $organization)) {
            return true;
        }
        if ($kr->owner_id !== null && (int) $kr->owner_id === (int) $actor->id) {
            return true;
        }
        $objectiveOwner = Objective::query()
            ->where('organization_id', $organization->id)
            ->where('id', $kr->objective_id)
            ->value('owner_id');

        return $objectiveOwner !== null && (int) $objectiveOwner === (int) $actor->id;
    }

    public function recordMeasurement(User $user, Organization $organization, Membership $actor, Indicator $indicator): bool
    {
        if ($indicator->organization_id !== $organization->id) {
            return false;
        }
        if ($this->manage($user, $organization)) {
            return true;
        }
        if ($indicator->owner_id !== null && (int) $indicator->owner_id === (int) $actor->id) {
            return true;
        }
        $objectiveOwner = Objective::query()
            ->where('organization_id', $organization->id)
            ->where('id', $indicator->objective_id)
            ->value('owner_id');

        return $objectiveOwner !== null && (int) $objectiveOwner === (int) $actor->id;
    }

    public function updateInitiative(User $user, Organization $organization, Membership $actor, Initiative $initiative): bool
    {
        return $initiative->organization_id === $organization->id
            && ($this->manage($user, $organization) || (int) $initiative->owner_id === (int) $actor->id);
    }
}
