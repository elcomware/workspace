<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;

/** Shared effective roster facts; never derive a reporting line from a display name. */
final class ContributionScope
{
    public function __construct(private readonly ReviewStaffDirectory $people, private readonly ReviewScopeDirectory $access, private readonly AccessControl $control) {}

    /** @return array{Membership,bool} */
    public function actor(Organization $organization, Membership $actor): array
    {
        $member = $this->control->activeMembership($actor->user()->firstOrFail(), $organization);
        if ($member === null || $member->id !== $actor->id) {
            throw new AuthorizationException;
        }
        $permissions = $this->control->effectivePermissionCodes($member);

        return [$member, in_array('strategy.manage', $permissions, true) || in_array('access.manage', $permissions, true)];
    }

    /** @return array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} */
    public function facts(int $organizationId, string $date): array
    {
        $staff = [];
        foreach ($this->people->onDate($organizationId, $date) as $person) {
            $staff[$person->employeeId] = $person;
        }

        return ['structure' => $this->access->onDate($organizationId, $date), 'staff' => $staff];
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} $facts */
    public function exists(array $facts, string $scope, ?int $id): bool
    {
        return match ($scope) {
            'organization' => $id === null,
            'unit' => $id !== null && isset($facts['structure']->units[$id]),
            'team' => $id !== null && isset($facts['structure']->teams[$id]),
            'employee' => $id !== null && isset($facts['staff'][$id]),
            default => false,
        };
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} $facts */
    public function unit(array $facts, string $scope, ?int $id): ?int
    {
        return match ($scope) {
            'unit' => $id,
            'team' => $id === null ? null : ($facts['structure']->teams[$id]->unitId ?? null),
            'employee' => $id === null ? null : ($facts['staff'][$id]->unitId ?? null),
            default => null,
        };
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} $facts */
    public function withinUnit(array $facts, ?int $unitId, int $rootId): bool
    {
        $seen = [];
        while ($unitId !== null && ! isset($seen[$unitId])) {
            if ($unitId === $rootId) {
                return true;
            }
            $seen[$unitId] = true;
            $unitId = $facts['structure']->units[$unitId]->parentId ?? null;
        }

        return false;
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} $facts */
    public function contains(array $facts, string $parentScope, ?int $parentId, string $scope, ?int $id): bool
    {
        if (! $this->exists($facts, $scope, $id) || ! $this->exists($facts, $parentScope, $parentId)) {
            return false;
        }
        if ($parentScope === 'organization') {
            return $scope !== 'organization';
        }
        if ($parentScope === 'unit' && $parentId !== null) {
            return ! ($scope === 'unit' && $id === $parentId)
                && $this->withinUnit($facts, $this->unit($facts, $scope, $id), $parentId);
        }
        if ($parentScope === 'team' && $parentId !== null && $scope === 'employee' && $id !== null) {
            $member = $facts['staff'][$id]->membershipId ?? null;

            return $member !== null && in_array($member, $facts['structure']->teams[$parentId]->membershipIds, true);
        }

        return false;
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} $facts */
    public function owns(array $facts, string $scope, ?int $id, int $member): bool
    {
        if ($id === null) {
            return false;
        }

        return match ($scope) {
            'unit' => ($facts['structure']->units[$id]->leadMembershipId ?? null) === $member,
            'team' => ($facts['structure']->teams[$id]->leadMembershipId ?? null) === $member,
            'employee' => ($facts['staff'][$id]->membershipId ?? null) === $member,
            default => false,
        };
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int, ReviewStaffMember>} $facts */
    public function supervises(array $facts, string $scope, ?int $id, int $member, ?int $parentTeam = null): bool
    {
        if ($id === null) {
            return false;
        }
        if ($scope !== 'employee') {
            // A unit/team lead owns its goal; an independent ancestor leads approval.
            if ($this->owns($facts, $scope, $id, $member)) {
                return false;
            }
            $unitId = match ($scope) {
                'unit' => $facts['structure']->units[$id]->parentId ?? null,
                'team' => $facts['structure']->teams[$id]->unitId ?? null,
                default => null,
            };
            $seen = [];
            while ($unitId !== null && ! isset($seen[$unitId])) {
                if ($this->owns($facts, 'unit', $unitId, $member)) {
                    return true;
                }
                $seen[$unitId] = true;
                $unitId = $facts['structure']->units[$unitId]->parentId ?? null;
            }

            return false;
        }
        $employee = $facts['staff'][$id] ?? null;
        if ($employee === null || $employee->membershipId === $member) {
            return false;
        }
        if ($employee->recordedManagerId !== null
            && ($facts['staff'][$employee->recordedManagerId]->membershipId ?? null) === $member) {
            return true;
        }
        if ($employee->unitId !== null && $this->owns($facts, 'unit', $employee->unitId, $member)) {
            return true;
        }

        return $parentTeam !== null && $this->owns($facts, 'team', $parentTeam, $member)
            && $this->contains($facts, 'team', $parentTeam, 'employee', $id);
    }
}
