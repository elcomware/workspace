<?php

namespace Modules\Access\Services;

use App\Models\Membership;
use Modules\Access\Models\Unit;
use Modules\Access\Models\UnitAction;

/**
 * Who may plan, edit and review unit actions (prototype scripts/units.mjs):
 * a director (org-wide units.manage) acts on every unit; a unit lead, or a
 * member with units.manage scoped to that unit, acts on that unit; an owner
 * edits their own action; only the named reviewer (or a director) who is not
 * the owner decides a submitted action.
 */
final class UnitDeskRules
{
    /** @var array<string, array<int, string>> */
    private array $codes = [];

    public function __construct(private readonly AccessContext $access) {}

    public function director(Membership $member): bool
    {
        return $this->grants($member, null);
    }

    public function leads(Membership $member, Unit $unit): bool
    {
        return $unit->lead_id === $member->id || $this->grants($member, $unit->id);
    }

    public function canCreate(Membership $member, Unit $unit): bool
    {
        return $this->director($member) || $this->leads($member, $unit);
    }

    public function mayEdit(Membership $member, UnitAction $action, Unit $unit): bool
    {
        return $this->director($member) || $action->owner_id === $member->id || $this->leads($member, $unit);
    }

    public function mayReview(Membership $member, UnitAction $action): bool
    {
        return $action->owner_id !== $member->id && ($this->director($member) || $action->reviewer_id === $member->id);
    }

    private function grants(Membership $member, ?int $unitId): bool
    {
        $key = $member->id.':'.($unitId ?? 0);
        $this->codes[$key] ??= $this->access->effectivePermissionCodes($member, $unitId);

        return in_array('units.manage', $this->codes[$key], true) || in_array('access.manage', $this->codes[$key], true);
    }
}
