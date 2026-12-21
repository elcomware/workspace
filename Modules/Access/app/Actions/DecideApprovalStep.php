<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;

final class DecideApprovalStep
{
    public function __construct(
        private readonly AccessContext $access,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(
        Organization $organization,
        Membership $actor,
        ApprovalRequest $request,
        ApprovalStep $step,
        string $decision,
        ?string $reason = null,
    ): ApprovalRequest {
        if ($request->organization_id !== $organization->id || $step->organization_id !== $organization->id || $step->request_id !== $request->id) {
            abort(404);
        }

        if ($request->requested_by === $actor->id) {
            throw ValidationException::withMessages(['decision' => 'You cannot approve or reject your own request.']);
        }

        if (! $this->access->canDecideApprovalStep($actor, $request, $step)) {
            throw ValidationException::withMessages(['decision' => 'This step cannot be decided by your membership.']);
        }

        return DB::transaction(function () use ($organization, $actor, $request, $step, $decision, $reason): ApprovalRequest {
            $lockedRequest = ApprovalRequest::query()->lockForUpdate()->findOrFail($request->id);
            $lockedStep = ApprovalStep::query()->lockForUpdate()->findOrFail($step->id);

            if ($lockedStep->decision !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This approval step has already been decided.']);
            }

            $lockedStep->update([
                'decision' => $decision,
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'decided_at' => now(),
            ]);

            if ($decision === 'rejected') {
                $lockedRequest->update(['status' => 'rejected']);
            } elseif (! $lockedRequest->steps()->where('decision', '!=', 'approved')->exists()) {
                $lockedRequest->update(['status' => 'approved']);
            }

            $this->audit->record($organization, $actor, 'approval.step_decided', 'approval_step', $lockedStep->id, [
                'request_id' => $lockedRequest->id,
                'decision' => $decision,
                'status' => $lockedRequest->status,
            ]);

            return $lockedRequest->load('steps');
        });
    }
}
