<?php

namespace Modules\Access\Jobs;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\StaffMembershipAuthority;

final class SendStaffPasswordReset implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 75;

    public function __construct(private readonly int $organizationId, private readonly int $actorId, private readonly int $targetId, private readonly int $targetUserId) {}

    public function handle(AccessContext $access, StaffMembershipAuthority $authority, AuditLogger $audit): void
    {
        DB::transaction(function () use ($access, $authority, $audit): void {
            $organization = Organization::query()->whereKey($this->organizationId)->lockForUpdate()->first();
            $actor = Membership::query()->where('organization_id', $this->organizationId)->whereKey($this->actorId)->first();
            $target = Membership::query()->where('organization_id', $this->organizationId)->whereKey($this->targetId)->lockForUpdate()->first();
            if ($organization === null || $actor === null || $target === null || $target->status !== 'active' || $target->user_id !== $this->targetUserId) {
                return;
            }
            try {
                $access->lockGlobalPermission($organization, $actor, 'access.staff_accounts.view');
                $access->lockGlobalPermission($organization, $actor, 'access.staff_security.view');
                $access->lockGlobalPermission($organization, $actor, 'access.staff_security.request_reset');
            } catch (AuthorizationException) {
                return;
            }
            if (! $authority->canChange($organization, $actor, $target->id)) {
                return;
            }
            $recipient = User::query()->whereKey($target->user_id)->whereNotNull('email_verified_at')->sharedLock()->first();
            if ($recipient === null) {
                return;
            }
            // Laravel's reset broker owns token generation, expiry, throttling and delivery.
            // No token or reset link is exposed to a staff administrator or the audit log.
            $status = Password::broker()->sendResetLink(['email' => $recipient->email]);
            if ($status === Password::RESET_LINK_SENT) {
                $audit->record($organization, $actor, 'member.password_reset_sent', 'membership', $target->id, []);
            }
        });
    }
}
