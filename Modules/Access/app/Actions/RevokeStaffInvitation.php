<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Invitation;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;

final readonly class RevokeStaffInvitation
{
    public function __construct(private AccessContext $access, private AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, int $id, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $id, $reason): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_invitations.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_invitations.revoke');
            $invitation = Invitation::query()->where('organization_id', $organization->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($invitation->accepted_at !== null || $invitation->revoked_at !== null || $invitation->expires_at->lte(now())) {
                throw ValidationException::withMessages(['invitation' => __('Only a pending invitation can be revoked.')]);
            }
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            $invitation->update(['scheduled_expires_at' => $invitation->expires_at, 'expires_at' => now()->subSecond(), 'revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reason' => $reason]);
            $this->audit->record($organization, $actor, 'invitation.revoked', 'invitation', $invitation->id, ['reason' => $reason]);
        }, 3);
    }
}
