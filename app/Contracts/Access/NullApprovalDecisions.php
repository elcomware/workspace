<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;

final class NullApprovalDecisions implements ApprovalDecisions
{
    public function decide(Organization $organization, Membership $actor, int $approvalId, bool $approve, ?string $note = null): void
    {
        throw ValidationException::withMessages(['decision' => 'Approvals are not available.']);
    }
}
