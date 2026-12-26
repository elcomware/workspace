<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Jobs\SendStaffPasswordReset;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\StaffMembershipAuthority;

final readonly class RequestStaffPasswordReset
{
    public function __construct(private AccessContext $access, private StaffMembershipAuthority $authority, private AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, int $targetId, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $targetId, $reason): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_accounts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_security.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_security.request_reset');
            $target = Membership::query()->where('organization_id', $organization->id)->whereKey($targetId)->lockForUpdate()->firstOrFail();
            abort_unless($this->authority->canChange($organization, $actor, $target->id), 403);
            if ($target->status !== 'active' || ! User::query()->whereKey($target->user_id)->whereNotNull('email_verified_at')->sharedLock()->first(['id'])) {
                throw ValidationException::withMessages(['reason' => __('Choose an active staff account with a verified email.')]);
            }
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            $this->audit->record($organization, $actor, 'member.password_reset_requested', 'membership', $target->id, ['reason' => $reason]);
            Bus::dispatch((new SendStaffPasswordReset($organization->id, $actor->id, $target->id, $target->user_id))->onQueue('mail')->afterCommit());
        });
    }
}
