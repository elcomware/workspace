<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\ConfigurationApproval;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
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
        ?string $configurationBinding = null,
    ): ApprovalRequest {
        if ($request->organization_id !== $organization->id || $step->organization_id !== $organization->id || $step->request_id !== $request->id) {
            abort(404);
        }

        if ($request->requested_by === $actor->id) {
            throw ValidationException::withMessages(['decision' => 'You cannot approve or reject your own request.']);
        }

        return DB::transaction(function () use ($organization, $actor, $request, $step, $decision, $reason, $configurationBinding): ApprovalRequest {
            // Decide against the same locked request for every approver. A stale open
            // step cannot add an approval once another approver has closed the request.
            $lockedRequest = ApprovalRequest::query()->where('organization_id', $organization->id)
                ->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $lockedStep = ApprovalStep::query()->where('organization_id', $organization->id)
                ->where('request_id', $lockedRequest->id)->whereKey($step->id)->lockForUpdate()->firstOrFail();

            if ($lockedRequest->protected_purpose !== null || $configurationBinding !== null) {
                abort_unless($lockedRequest->protected_purpose === ConfigurationApproval::PURPOSE
                    && $lockedRequest->protected_binding !== null && $configurationBinding !== null
                    && hash_equals($lockedRequest->protected_binding, $configurationBinding), 404);
            }
            $currentActor = Membership::query()->where('organization_id', $organization->id)->whereKey($actor->id)
                ->where('user_id', $actor->user_id)->where('status', 'active')->lockForUpdate()->first();
            $user = $currentActor === null ? null : User::query()->find($currentActor->user_id);
            if ($currentActor === null || $user === null || ! $user->hasVerifiedEmail()
                || ! $this->access->canDecideApprovalStep($currentActor, $lockedRequest, $lockedStep)
                || ($configurationBinding !== null && ($user->id === $lockedRequest->protected_author_user_id
                    || ! $this->access->hasPermission($user, $organization, 'access.manage')))) {
                throw ValidationException::withMessages(['decision' => 'This step cannot be decided by your membership.']);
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

            $this->audit->record($organization, $currentActor, 'approval.step_decided', 'approval_step', $lockedStep->id, [
                'request_id' => $lockedRequest->id,
                'decision' => $decision,
                'status' => $lockedRequest->status,
            ]);

            return $lockedRequest->load('steps');
        });
    }
}
