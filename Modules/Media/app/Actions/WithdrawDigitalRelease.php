<?php

namespace Modules\Media\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\MediaDigitalRelease;

final class WithdrawDigitalRelease
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $releaseId): void
    {
        DB::transaction(function () use ($organization, $actor, $releaseId): void {
            $member = $this->access->lockGlobalPermission($organization, $actor, 'access.manage');
            $release = MediaDigitalRelease::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($releaseId);
            if ($release->withdrawn_at === null) {
                $release->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $member->id])->save();
                $this->audit->record($organization, $member, 'media.digital_release_withdrawn', 'digital_release', $release->id);
            }
        });
    }
}
