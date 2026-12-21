<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;
use Modules\Access\Services\AuditLogger;

final class CreateApprovalRequest
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{subject: string, approver_ids: array<int, int>} $data */
    public function handle(Organization $organization, Membership $actor, array $data): ApprovalRequest
    {
        $approverIds = array_values(array_unique(array_map('intval', $data['approver_ids'])));
        if ($approverIds === []) {
            throw ValidationException::withMessages(['approver_ids' => 'Choose at least one approver.']);
        }

        if (in_array($actor->id, $approverIds, true)) {
            throw ValidationException::withMessages(['approver_ids' => 'Self-approval is not permitted. Choose another member.']);
        }

        $validCount = Membership::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereIn('id', $approverIds)
            ->count();

        if ($validCount !== count($approverIds)) {
            throw ValidationException::withMessages(['approver_ids' => 'All approvers must be active members of this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $approverIds): ApprovalRequest {
            $request = ApprovalRequest::create([
                'organization_id' => $organization->id,
                'subject' => trim($data['subject']),
                'requested_by' => $actor->id,
                'requested_at' => now(),
                'status' => 'pending',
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
