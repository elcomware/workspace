<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class RecordLearningCompletion
{
    public function __construct(private CurriculumAuthority $authority, private CompletionEvidence $evidence, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $grantId): LearningCompletionRecord
    {
        return DB::transaction(function () use ($organization, $actor, $grantId): LearningCompletionRecord {
            $actor = $this->authority->lock($organization, $actor);
            $grant = LearningGrant::query()->where('organization_id', $organization->id)->whereKey($grantId)->lockForUpdate()->first();
            if ($grant === null || $grant->user_id === $actor->user_id) {
                $this->authority->invalid('completion', 'This completion cannot be recorded.');
            }
            $existing = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', $grantId)->first();
            if ($existing !== null) {
                return $existing;
            }
            $evidence = $this->evidence->evaluate($grant);
            if (! $evidence['eligible']) {
                $this->authority->invalid('completion', 'The required learning evidence is not complete.');
            }
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($grant->offering_id)->firstOrFail();
            $learner = User::query()->whereKey($grant->user_id)->firstOrFail();
            $record = LearningCompletionRecord::query()->create(['organization_id' => $organization->id, 'grant_id' => $grantId, 'release_id' => $grant->release_id, 'user_id' => $grant->user_id, 'policy_id' => $evidence['policyId'], 'recorded_by' => $actor->id, 'reference' => (string) Str::ulid(), 'locale' => $offering->locale, 'issuer_name' => $organization->name, 'learner_name' => $learner->name, 'course_title' => $offering->title, 'evidence' => $evidence, 'recorded_at' => now()]);
            $this->audit->record($organization, $actor, 'learning.completion_recorded', 'learning_completion_record', $record->id, []);

            return $record;
        });
    }
}
