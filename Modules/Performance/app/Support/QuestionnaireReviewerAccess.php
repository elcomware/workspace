<?php

namespace Modules\Performance\Support;

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\Organization;

final class QuestionnaireReviewerAccess
{
    public function __construct(private readonly ReviewScopeDirectory $scopes) {}

    public function scope(Organization $org, string $date): ReviewScopeSnapshot
    {
        return $this->scopes->onDate($org->id, $date);
    }

    public function canRepresent(Membership $member, ReviewStaffMember $person, \stdClass $target, ReviewScopeSnapshot $scope): bool
    {
        if ($target->role !== 'self' || ! in_array($target->subject_kind, ['team', 'unit'], true)) {
            return true;
        }
        if ($target->subject_kind === 'team') {
            $team = $scope->teams[(int) $target->team_id] ?? null;

            return $team !== null && in_array($member->id, $team->membershipIds, true);
        }

        $wanted = (int) $target->unit_id;
        $unitId = $person->unitId;
        $visited = [];
        while ($unitId !== null && isset($scope->units[$unitId]) && ! isset($visited[$unitId])) {
            if ($unitId === $wanted) {
                return true;
            }
            if (! (bool) $target->include_descendants) {
                return false;
            }
            $visited[$unitId] = true;
            $unitId = $scope->units[$unitId]->parentId;
        }

        return false;
    }
}
