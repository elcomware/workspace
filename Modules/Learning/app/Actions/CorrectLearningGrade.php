<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningGradeCorrection;
use Modules\Learning\Services\AssessmentScoring;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class CorrectLearningGrade
{
    public function __construct(private CurriculumAuthority $authority, private AssessmentScoring $scoring, private AuditTrail $audit) {}

    /** @param array<string,mixed> $marks */
    public function handle(Organization $organization, Membership $actor, int $attemptId, int $expectedRevision, array $marks, string $feedback, string $reason): LearningGradeCorrection
    {
        return DB::transaction(function () use ($organization, $actor, $attemptId, $expectedRevision, $marks, $feedback, $reason): LearningGradeCorrection {
            $actor = $this->authority->lock($organization, $actor);
            $attempt = LearningAttempt::query()->where('organization_id', $organization->id)->whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null || $attempt->state !== 'graded' || $attempt->released_at === null || $attempt->score === null || $attempt->answers === null || $attempt->user_id === $actor->user_id || strlen($feedback) > 16000 || trim($reason) === '' || mb_strlen($reason) > 1000) {
                $this->authority->invalid('assessment', 'This grade cannot be corrected.');
            }
            $previous = LearningGradeCorrection::query()->where('organization_id', $organization->id)->where('attempt_id', $attemptId)->orderByDesc('revision')->first();
            $revision = $previous === null ? 0 : $previous->revision;
            if ($expectedRevision !== $revision || $revision >= 100) {
                $this->authority->invalid('assessment', 'The grade has changed. Reload before correcting it.');
            }
            $version = LearningAssessmentVersion::query()->where('organization_id', $organization->id)->whereKey($attempt->version_id)->firstOrFail();
            $result = $this->scoring->score($version->definition, $attempt->answers, $marks);
            if ($result['pending'] !== [] || $result['score'] === null) {
                $this->authority->invalid('marks', 'Complete the rubric before finalizing the grade.');
            }
            $row = LearningGradeCorrection::query()->create(['organization_id' => $organization->id, 'attempt_id' => $attemptId, 'revision' => $revision + 1, 'corrected_by' => $actor->id, 'marks' => $marks, 'score' => $result['score'], 'passed' => $result['passed'], 'feedback' => $feedback, 'reason' => trim($reason)]);
            $this->audit->record($organization, $actor, 'learning.grade_corrected', 'learning_attempt', $attemptId, ['revision' => $row->revision]);

            return $row;
        });
    }
}
