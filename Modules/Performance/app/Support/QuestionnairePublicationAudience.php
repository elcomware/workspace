<?php

namespace Modules\Performance\Support;

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;

final class QuestionnairePublicationAudience
{
    public function __construct(private readonly ReviewScopeDirectory $scopes, private readonly ReviewStaffDirectory $staff) {}

    /** Manager/lead identity to freeze, never a grant solely because of a reviewer assignment. */
    public function lead(Organization $org, \stdClass $target, string $date): ?int
    {
        return match ($target->subject_kind) {
            'team' => $this->scopes->leadMembershipId($org->id, 'team', (int) $target->team_id, $date),
            'unit' => $this->scopes->leadMembershipId($org->id, 'unit', (int) $target->unit_id, $date),
            'employee' => $this->staff->managerMembershipId($org->id, (int) $target->employee_id, $date),
            default => null,
        };
    }

    public function subject(Organization $org, \stdClass $target, string $date): ?int
    {
        return $target->subject_kind === 'employee' && $target->employee_id !== null ? $this->staff->membershipIdForEmployee($org->id, (int) $target->employee_id, $date) : null;
    }

    public function isSubject(Organization $org, Membership $member, \stdClass $target, string $date): bool
    {
        $subject = $this->subject($org, $target, $date);

        return $subject !== null && $subject === $member->id;
    }
}
