<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Services\AssessmentScoring;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\FacilitatorAuthority;

final readonly class MarkLearningAttempt
{
    public function __construct(private CurriculumAuthority $authority, private AssessmentScoring $scoring, private AuditTrail $audit, private FacilitatorAuthority $facilitator) {}

    /** @param array<string,mixed> $marks */
    public function handle(Organization $organization, Membership $actor, int $attemptId, array $marks, string $feedback): LearningAttempt
    {
        return DB::transaction(function () use ($organization, $actor, $attemptId, $marks, $feedback): LearningAttempt {
            $actor = $this->facilitator->lockForMarking($organization, $actor, $attemptId);
            $attempt = LearningAttempt::query()->where('organization_id', $organization->id)->whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null || $attempt->state !== 'pending_marking' || $attempt->user_id === $actor->user_id || $attempt->answers === null || strlen($feedback) > 16000) {
                $this->authority->invalid('assessment', 'This assessment cannot be marked.');
            }
            $version = LearningAssessmentVersion::query()->where('organization_id', $organization->id)->whereKey($attempt->version_id)->firstOrFail();
            $result = $this->scoring->score($version->definition, $attempt->answers, $marks);
            if ($result['pending'] !== []) {
                $this->authority->invalid('marks', 'Complete the rubric before finalizing the grade.');
            }
            $attempt->update(['marks' => $marks, 'state' => 'graded', 'score' => $result['score'], 'passed' => $result['passed'], 'graded_by' => $actor->id, 'feedback' => $feedback, 'released_at' => $version->definition['feedback'] === 'immediate' ? now() : null]);
            $this->audit->record($organization, $actor, 'learning.attempt_marked', 'learning_attempt', $attemptId, []);

            return $attempt;
        });
    }
}
