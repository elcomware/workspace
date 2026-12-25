<?php

namespace Modules\Learning\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Services\AssessmentScoring;
use Modules\Learning\Services\AttemptEvidence;
use Modules\Learning\Services\LearnerAccess;

final readonly class SubmitLearningAttempt
{
    public function __construct(private LearnerAccess $access, private AssessmentScoring $scoring, private AttemptEvidence $evidence) {}

    /** @param array<string,mixed> $answers */
    public function handle(User $learner, int $grantId, int $attemptId, array $answers): LearningAttempt
    {
        return DB::transaction(function () use ($learner, $grantId, $attemptId, $answers): LearningAttempt {
            $locked = LearningGrant::query()->where('user_id', $learner->id)->whereKey($grantId)->lockForUpdate()->first();
            $grant = $locked === null ? null : $this->access->active($learner, $grantId);
            if ($grant === null) {
                $this->invalid();
            }
            $attempt = LearningAttempt::query()->where('organization_id', $grant->organization_id)->where('grant_id', $grantId)->where('user_id', $learner->id)->whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null) {
                $this->invalid();
            }
            $version = LearningAssessmentVersion::query()->where('organization_id', $grant->organization_id)->where('release_id', $grant->release_id)->whereKey($attempt->version_id)->firstOrFail();
            $answers = $this->scoring->answers($version->definition, $answers);
            $this->evidence->verify($attempt, $version->definition, $answers);
            if ($attempt->state !== 'started') {
                if ($attempt->answers === $answers && in_array($attempt->state, ['pending_marking', 'graded'], true)) {
                    return $attempt;
                }
                $this->invalid();
            }
            if ($attempt->deadline_at !== null && $attempt->deadline_at <= now()) {
                $this->invalid();
            }
            $result = $this->scoring->score($version->definition, $answers, []);
            $graded = $result['pending'] === [];
            $attempt->update(['answers' => $answers, 'draft_answers' => null, 'state' => $graded ? 'graded' : 'pending_marking', 'submitted_at' => now(), 'score' => $result['score'], 'passed' => $result['passed'], 'released_at' => $graded && $version->definition['feedback'] === 'immediate' ? now() : null]);

            return $attempt;
        });
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['assessment' => __('This assessment attempt is not available.')]);
    }
}
