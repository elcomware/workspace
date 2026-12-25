<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class SetLearningFacilitator
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $offeringId, int $membershipId, bool $active): void
    {
        DB::transaction(function () use ($organization, $actor, $offeringId, $membershipId, $active): void {
            $actor = $this->authority->lock($organization, $actor);
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->lockForUpdate()->first();
            $member = Membership::query()->where('organization_id', $organization->id)->whereKey($membershipId)->first();
            if ($offering === null || $member === null || ($active && $member->status !== 'active')) {
                $this->authority->invalid('facilitator', 'Choose an active team member for this offering.');
            }
            $query = DB::table('learning_facilitators')->where('organization_id', $organization->id)->where('offering_id', $offeringId)->where('membership_id', $membershipId);
            $row = $query->first();
            if (($row !== null && (bool) $row->active === $active) || ($row === null && ! $active)) {
                return;
            }
            if ($row === null && DB::table('learning_facilitators')->where('organization_id', $organization->id)->where('offering_id', $offeringId)->count() >= 100) {
                $this->authority->invalid('facilitator', 'This offering has reached its facilitator limit.');
            }
            if ($row === null) {
                DB::table('learning_facilitators')->insert(['organization_id' => $organization->id, 'offering_id' => $offeringId, 'membership_id' => $membershipId, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $query->update(['active' => $active, 'updated_at' => now()]);
            }
            $this->audit->record($organization, $actor, 'learning.facilitator_changed', 'learning_offering', $offeringId, ['membership_id' => $membershipId, 'active' => $active]);
        });
    }
}
