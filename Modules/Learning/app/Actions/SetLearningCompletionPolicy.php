<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCompletionPolicy;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class SetLearningCompletionPolicy
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $offeringId, string $rule): void
    {
        DB::transaction(function () use ($organization, $actor, $offeringId, $rule): void {
            $actor = $this->authority->lock($organization, $actor);
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->lockForUpdate()->first();
            if ($offering === null || $offering->state !== 'draft' || ! in_array($rule, ['none', 'lessons', 'summative'], true)) {
                $this->authority->invalid('completion', 'Set completion rules before opening registration.');
            }
            $policy = LearningCompletionPolicy::query()->where('organization_id', $organization->id)->where('offering_id', $offeringId)->first();
            if ($policy?->frozen_at !== null) {
                $this->authority->invalid('completion', 'Set completion rules before opening registration.');
            }
            if ($rule === 'none') {
                $policy?->delete();
            } else {
                LearningCompletionPolicy::query()->updateOrCreate(['organization_id' => $organization->id, 'offering_id' => $offeringId], ['release_id' => $offering->release_id, 'rule' => $rule]);
            }
            $this->audit->record($organization, $actor, 'learning.completion_policy_set', 'learning_offering', $offeringId, ['rule' => $rule]);
        });
    }
}
