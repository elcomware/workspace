<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;

final class ReviewRoster
{
    public function __construct(
        private readonly ReviewStaffDirectory $staff,
        private readonly ReviewScopeDirectory $scopes,
    ) {}

    /**
     * Read-only launch proposal; no assignment or permission is granted here.
     * The date uses the application's local calendar; past reporting lines require confirmation.
     *
     * @return array{subjects: list<array{employee_id: int, name: string, unit_id: int|null, manager_id: int|null, manager_source: string, peer_id: null}>, reviewers: list<array{employee_id: int, name: string}>, fingerprint: string, options: array{individual: list<array{id:int, name:string}>, team: list<array{id:int, name:string}>, unit: list<array{id:int, name:string}>}}|null
     */
    public function preview(int $organizationId, string $date, string $scope, ?int $id = null, bool $includeDescendants = false): ?array
    {
        $structure = $this->scopes->onDate($organizationId, $date);
        $subjects = $this->staff->onDate($organizationId, $date);
        $today = now()->toDateString();
        $currentStaff = $date === $today ? $subjects : $this->staff->onDate($organizationId, $today);
        $activeAccounts = array_fill_keys($structure->activeMembershipIds, true);
        $reviewers = [];
        $byMembership = [];
        $eligible = [];
        foreach ($currentStaff as $person) {
            if ($person->membershipId === null || ! isset($activeAccounts[$person->membershipId])) {
                continue;
            }
            $reviewers[] = ['employee_id' => $person->employeeId, 'name' => $person->name];
            $byMembership[$person->membershipId] = $person->employeeId;
            $eligible[$person->employeeId] = true;
        }

        $team = $scope === 'team' && $id !== null ? ($structure->teams[$id] ?? null) : null;
        $unitIds = [];
        $teamMembers = $team === null ? [] : array_fill_keys($team->membershipIds, true);
        if ($scope === 'unit' && $id !== null && isset($structure->units[$id])) {
            $unitIds[$id] = true;
            if ($includeDescendants) {
                $children = [];
                foreach ($structure->units as $unit) {
                    if ($unit->parentId !== null) {
                        $children[$unit->parentId][] = $unit->id;
                    }
                }
                $pending = [$id];
                while ($pending !== []) {
                    $parent = array_pop($pending);
                    foreach ($children[$parent] ?? [] as $child) {
                        if (! isset($unitIds[$child])) {
                            $unitIds[$child] = true;
                            $pending[] = $child;
                        }
                    }
                }
            }
        }

        if (! in_array($scope, ['individual', 'team', 'unit', 'organization'], true)
            || ($scope === 'organization' && $id !== null)
            || ($scope === 'individual' && $id === null)
            || ($scope === 'team' && $team === null)
            || ($scope === 'unit' && $unitIds === [])) {
            return null;
        }

        $rows = [];
        foreach ($subjects as $subject) {
            $included = match ($scope) {
                'individual' => $subject->employeeId === $id,
                'team' => $subject->membershipId !== null && isset($teamMembers[$subject->membershipId]),
                'unit' => $subject->unitId !== null && isset($unitIds[$subject->unitId]),
                default => true,
            };
            if (! $included) {
                continue;
            }

            $manager = null;
            $source = 'unresolved';
            if ($date === $today) {
                if ($subject->recordedManagerId !== null) {
                    $manager = $subject->recordedManagerId;
                    $source = 'recorded_manager';
                } elseif ($team !== null && $team->leadMembershipId !== null) {
                    $manager = $byMembership[$team->leadMembershipId] ?? null;
                    $source = 'team_lead';
                } elseif ($subject->unitId !== null) {
                    $head = $structure->units[$subject->unitId]->leadMembershipId ?? null;
                    $manager = $head === null ? null : ($byMembership[$head] ?? null);
                    $source = 'unit_head';
                }
                if ($manager === null || $manager === $subject->employeeId || ! isset($eligible[$manager])) {
                    $manager = null;
                    $source = 'unresolved';
                }
            }
            $rows[] = [
                'employee_id' => $subject->employeeId,
                'name' => $subject->name,
                'unit_id' => $subject->unitId,
                'manager_id' => $manager,
                'manager_source' => $source,
                'peer_id' => null,
            ];
        }

        if ($scope === 'individual' && $rows === []) {
            return null;
        }

        // Canonical preview identity detects scope, subject, suggestion and eligibility changes.
        $fingerprintRows = array_map(static fn (array $row): array => [
            $row['employee_id'], $row['unit_id'], $row['manager_id'], $row['manager_source'],
        ], $rows);
        usort($fingerprintRows, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $reviewerIds = array_column($reviewers, 'employee_id');
        sort($reviewerIds);
        $fingerprint = hash('sha256', json_encode([
            $organizationId, $date, $scope, $id, $scope === 'unit' && $includeDescendants,
            $fingerprintRows, $reviewerIds,
        ], JSON_THROW_ON_ERROR));

        return [
            'fingerprint' => $fingerprint,
            'subjects' => $rows,
            'reviewers' => $reviewers,
            'options' => [
                'individual' => array_map(static fn ($person) => ['id' => $person->employeeId, 'name' => $person->name], $subjects),
                'team' => array_values(array_map(static fn ($team) => [
                    'id' => $team->id,
                    'name' => $team->name.' · '.($structure->units[$team->unitId]->name ?? '—'),
                ], $structure->teams)),
                'unit' => array_values(array_map(static fn ($unit) => ['id' => $unit->id, 'name' => $unit->name], $structure->units)),
            ],
        ];
    }
}
