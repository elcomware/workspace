<?php

namespace Modules\Portal\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Models\PortalAccess;

final class RevokePortalAccess
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, PortalAccess $access): PortalAccess
    {
        return DB::transaction(function () use ($organization, $actor, $access): PortalAccess {
            $locked = PortalAccess::query()
                ->where('organization_id', $organization->id)
                ->whereKey($access->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill(['revoked_at' => now()])->save();

            $this->audit->record($organization, $actor, 'portal.access.revoked', 'portal_access', $locked->id, [
                'project_id' => $locked->project_id,
                'user_id' => $locked->user_id,
            ]);

            return $locked;
        });
    }
}
