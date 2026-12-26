<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\StaffMembershipAuthority;

final readonly class UpdateMemberStatus
{
    public function __construct(private AuditLogger $audit, private AccessContext $access, private StaffMembershipAuthority $authority) {}

    public function handle(Organization $organization, Membership $actor, Membership $target, string $status, string $expected, string $reason): Membership
    {
        abort_unless($target->organization_id === $organization->id, 404);
        if (! in_array($status, ['active', 'suspended'], true)) {
            throw ValidationException::withMessages(['status' => __('Choose a supported membership status.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $target, $status, $expected, $reason): Membership {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_accounts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, $status === 'suspended' ? 'access.staff_accounts.suspend' : 'access.staff_accounts.reactivate');
            $target = Membership::query()->where('organization_id', $organization->id)->whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->authority->canChange($organization, $actor, $target->id), 403);
            if ($target->status !== $expected || $expected !== ($status === 'active' ? 'suspended' : 'active')) {
                throw ValidationException::withMessages(['expected_status' => __('The membership changed. Refresh and review its status.')]);
            }
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            if ($status === 'active' && ! User::query()->whereKey($target->user_id)->whereNotNull('email_verified_at')->sharedLock()->first(['id'])) {
                throw ValidationException::withMessages(['status' => __('The member must verify their email before reactivation.')]);
            }
            $target->update(['status' => $status]);
            $this->audit->record($organization, $actor, 'member.status_updated', 'membership', $target->id, ['from' => $expected, 'to' => $status, 'reason' => $reason]);

            return $target;
        }, 3);
    }
}
