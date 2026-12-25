<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAssessment;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class OpenLearningOffering
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private CompletionEvidence $completion) {}

    public function handle(Organization $organization, Membership $actor, int $offeringId): LearningOffering
    {
        return DB::transaction(function () use ($organization, $actor, $offeringId): LearningOffering {
            $actor = $this->authority->lock($organization, $actor);
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->lockForUpdate()->first();
            if ($offering === null || $offering->state === 'closed' || ($offering->ends_at !== null && $offering->ends_at <= now())) {
                $this->authority->invalid('offering', 'This offering is not available.');
            }
            if ($offering->state === 'draft') {
                if (LearningAssessment::query()->where('organization_id', $organization->id)->where('release_id', $offering->release_id)->where('state', 'draft')->exists()) {
                    $this->authority->invalid('offering', 'Publish the assessment drafts before opening registration.');
                }
                $this->completion->freeze($offering);
                $offering->update(['state' => 'open']);
                $this->audit->record($organization, $actor, 'learning.offering_opened', 'learning_offering', $offering->id, []);
            }

            return $offering;
        });
    }

    public function close(Organization $organization, Membership $actor, int $offeringId): LearningOffering
    {
        return DB::transaction(function () use ($organization, $actor, $offeringId): LearningOffering {
            $actor = $this->authority->lock($organization, $actor);
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->lockForUpdate()->first();
            if ($offering === null || $offering->state === 'draft') {
                $this->authority->invalid('offering', 'This offering is not available.');
            }
            if ($offering->state === 'open') {
                $offering->update(['state' => 'closed']);
                $this->audit->record($organization, $actor, 'learning.offering_closed', 'learning_offering', $offering->id, []);
            }

            return $offering;
        });
    }
}
