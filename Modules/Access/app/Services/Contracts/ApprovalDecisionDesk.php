<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\ApprovalDecisions;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;

final class ApprovalDecisionDesk implements ApprovalDecisions
{
    public function __construct(
        private readonly DecideApprovalStep $decideStep,
        private readonly AuditTrail $audit,
    ) {}

    public function decide(Organization $organization, Membership $actor, int $approvalId, bool $approve, ?string $note = null): void
    {
        $request = ApprovalRequest::query()->where('organization_id', $organization->id)->whereKey($approvalId)->firstOrFail();

        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['decision' => 'This request has already been decided.']);
        }
        if ($request->requested_by === $actor->id) {
            throw ValidationException::withMessages(['decision' => 'You cannot approve or reject your own request.']);
        }

        $step = $request->steps()->where('decision', 'pending')->first();
        if ($step instanceof ApprovalStep) {
            $this->decideStep->handle($organization, $actor, $request, $step, $approve ? 'approved' : 'rejected', $note);

            return;
        }

        $request->update(['status' => $approve ? 'approved' : 'rejected']);
        $this->audit->record($organization, $actor, 'approval.request.decided', 'approval_request', $request->id, [
            'status' => $request->status,
            'note' => $note,
        ]);
    }
}
