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

final class CreateApprovalRequest
{
    public function __construct(private readonly AuditLogger $audit, private readonly AccessContext $access) {}

    /** @param array{subject: string, approver_ids: array<int, int>} $data */
    public function handle(Organization $organization, Membership $actor, array $data, ?ConfigurationApproval $context = null): ApprovalRequest
    {
        $approverField = $context === null ? 'approver_ids' : 'reviewer_id';
        $approverIds = array_values(array_unique(array_map('intval', $data['approver_ids'])));
        if ($approverIds === []) {
            throw ValidationException::withMessages([$approverField => 'Choose at least one approver.']);
        }

        if (in_array($actor->id, $approverIds, true)) {
            throw ValidationException::withMessages([$approverField => 'Self-approval is not permitted. Choose another member.']);
        }

        $validCount = Membership::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereIn('id', $approverIds)
            ->count();

        if ($validCount !== count($approverIds)) {
            throw ValidationException::withMessages([$approverField => 'All approvers must be active members of this organisation.']);
        }

        if ($context !== null) {
            $reviewer = Membership::query()->where('organization_id', $organization->id)->whereKey($approverIds[0])->firstOrFail();
            $user = User::query()->find($reviewer->user_id);
            if (count($approverIds) !== 1 || ! preg_match('/^[a-f0-9]{64}$/D', $context->binding) || $user === null
                || $user->id === $actor->user_id || $user->id === $context->authorUserId
                || ! $this->access->hasPermission($user, $organization, 'access.manage')) {
                throw ValidationException::withMessages(['reviewer_id' => __('Choose an independent organisation access manager to review this version.')]);
            }
        }

        return DB::transaction(function () use ($organization, $actor, $data, $approverIds, $context): ApprovalRequest {
            $request = ApprovalRequest::create([
                'organization_id' => $organization->id,
                'subject' => trim($data['subject']),
                'requested_by' => $actor->id,
                'requested_at' => now(),
                'status' => 'pending',
                'protected_purpose' => $context === null ? null : ConfigurationApproval::PURPOSE,
                'protected_binding' => $context?->binding,
                'protected_author_user_id' => $context?->authorUserId,
            ]);

            foreach ($approverIds as $index => $approverId) {
                ApprovalStep::create([
                    'organization_id' => $organization->id,
                    'request_id' => $request->id,
                    'sequence' => $index + 1,
                    'approver_id' => $approverId,
                    'decision' => 'pending',
                ]);
            }

            $this->audit->record($organization, $actor, 'approval.requested', 'approval_request', $request->id, [
                'subject' => $request->subject,
                'approver_ids' => $approverIds,
            ]);

            return $request->load('steps');
        });
    }
}
