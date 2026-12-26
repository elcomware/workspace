<?php

namespace Modules\Portal\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Models\PortalInvitation;

final class RevokePortalAccess
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, PortalAccess $access, ?string $reason = null): PortalAccess
    {
        return DB::transaction(function () use ($organization, $actor, $access, $reason): PortalAccess {
            User::query()->lockForUpdate()->findOrFail($access->user_id);
            $locked = PortalAccess::query()
                ->where('organization_id', $organization->id)
                ->whereKey($access->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill(['revoked_at' => now()])->save();
            PortalInvitation::query()->where('organization_id', $organization->id)
                ->where('project_id', $locked->project_id)->where('user_id', $locked->user_id)
                ->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $this->audit->record($organization, $actor, 'portal.access.revoked', 'portal_access', $locked->id, [
                'project_id' => $locked->project_id,
                'user_id' => $locked->user_id,
            ] + ($reason === null ? [] : ['reason' => $reason]));

            return $locked;
        });
    }
}
