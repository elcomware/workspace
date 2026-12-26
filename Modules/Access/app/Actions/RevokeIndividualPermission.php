<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;

final readonly class RevokeIndividualPermission
{
    public function __construct(private AccessContext $access, private AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, int $grantId, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $grantId, $reason): void {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.individual_grants.revoke');
            $grant = DB::table('member_permission_grants')->where('organization_id', $organization->id)->where('id', $grantId)->lockForUpdate()->first();
            if ($grant === null || $grant->member_id === $actor->id) {
                throw ValidationException::withMessages(['grant' => __('Choose another member’s permission grant.')]);
            }
            if ($grant->revoked_at !== null) {
                return;
            }
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            DB::table('member_permission_grants')->where('organization_id', $organization->id)->where('id', $grantId)->update(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reason' => $reason, 'updated_at' => now()]);
            $this->audit->record($organization, $actor, 'access.individual_grant.revoked', 'member_permission_grant', $grantId, ['member_id' => $grant->member_id, 'permission_id' => $grant->permission_id]);
        }, 3);
    }
}
