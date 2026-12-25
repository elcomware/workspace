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

final readonly class SaveLearningAttemptDraft
{
    public function __construct(private LearnerAccess $access, private AssessmentScoring $scoring, private AttemptEvidence $evidence) {}

    /** @param array<string,mixed> $answers */
    public function handle(User $user, int $grantId, int $versionId, int $attemptId, int $revision, array $answers): bool
    {
        return DB::transaction(function () use ($user, $grantId, $versionId, $attemptId, $revision, $answers): bool {
            $locked = LearningGrant::query()->where('user_id', $user->id)->whereKey($grantId)->lockForUpdate()->first();
            $grant = $locked === null ? null : $this->access->active($user, $grantId);
            if ($grant === null) {
                return false;
            }
            $attempt = LearningAttempt::query()->where('organization_id', $grant->organization_id)->where('grant_id', $grantId)->where('version_id', $versionId)->where('user_id', $user->id)->whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null) {
                return false;
            }
            if ($attempt->state !== 'started' || $attempt->draft_revision !== $revision || ($attempt->deadline_at !== null && $attempt->deadline_at <= now())) {
                throw ValidationException::withMessages(['revision' => __('This attempt draft has changed or expired. Reload it before saving.')]);
            }
            $version = LearningAssessmentVersion::query()->where('organization_id', $grant->organization_id)->whereKey($attempt->version_id)->firstOrFail();
            $answers = $this->scoring->answers($version->definition, $answers, true);
            // Draft autosave only checks scoped reference/existence; final submit hashes evidence.
            $this->evidence->verify($attempt, $version->definition, $answers, checkBytes: false);
            $attempt->update(['draft_answers' => $answers, 'draft_revision' => $revision + 1]);

            return true;
        });
    }
}
