<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\TrainingPurchasePolicies;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class ConfigurePaidLearningOffering
{
    public function __construct(private CurriculumAuthority $authority, private TrainingPurchasePolicies $purchases, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $offeringId, string $code, string $currency, int $holdMinutes, ?int $accessDays): void
    {
        DB::transaction(function () use ($organization, $actor, $offeringId, $code, $currency, $holdMinutes, $accessDays): void {
            $actor = $this->authority->lock($organization, $actor);
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->lockForUpdate()->first();
            if ($offering === null || $offering->state !== 'draft' || $holdMinutes < 5 || $holdMinutes > 10080 || ($offering->mode === 'self_paced' && ($accessDays === null || $accessDays < 1 || $accessDays > 3660)) || ($offering->mode === 'cohort' && $accessDays !== null)) {
                $this->authority->invalid('offering', 'Set a valid paid offering hold and access period.');
            }
            $policy = $this->purchases->lock($organization->id, $code, $currency, today()->toDateString());
            if ($policy === null || ! is_numeric($policy->total) || bccomp($policy->total, '0', 4) <= 0) {
                $this->authority->invalid('purchase', 'Choose a reviewed training purchase policy.');
            }
            if (DB::table('learning_paid_policies')->where('organization_id', $organization->id)->where('purchase_policy_id', $policy->id)->where('offering_id', '!=', $offeringId)->exists()) {
                $this->authority->invalid('purchase', 'This training purchase policy is already assigned to an offering.');
            }
            DB::table('learning_paid_policies')->updateOrInsert(['organization_id' => $organization->id, 'offering_id' => $offeringId], ['purchase_policy_id' => $policy->id, 'offer_id' => $policy->offerId, 'offer_code' => $policy->offerCode, 'publication_hash' => $policy->publicationHash, 'seller_id' => $policy->sellerId, 'currency' => $policy->currency, 'minor_units' => $policy->minorUnits, 'total' => $policy->total, 'hold_minutes' => $holdMinutes, 'access_days' => $accessDays, 'reviewed_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($organization, $actor, 'learning.paid_policy_configured', 'learning_offering', $offeringId, ['purchase_policy_id' => $policy->id]);
        });
    }
}
