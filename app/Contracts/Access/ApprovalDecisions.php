<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

/**
 * Records a decision on an approval request opened through Approvals
 * (a leave request, an offer). Implemented by the Access module.
 */
#[Bind(NullApprovalDecisions::class)]
interface ApprovalDecisions
{
    /**
     * Approves or rejects the next pending step (or the request itself when it
     * has no steps). Throws a validation exception when the actor may not decide.
     */
    public function decide(Organization $organization, Membership $actor, int $approvalId, bool $approve, ?string $note = null): void;
}
