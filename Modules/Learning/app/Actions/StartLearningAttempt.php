<?php

namespace Modules\Learning\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Services\LearnerAccess;
use Modules\Learning\Services\LearningPlayer;

final readonly class StartLearningAttempt
{
    public function __construct(private LearnerAccess $access, private LearningPlayer $player) {}

    public function handle(User $learner, int $grantId, int $versionId, string $locale): LearningAttempt
    {
        return DB::transaction(function () use ($learner, $grantId, $versionId, $locale): LearningAttempt {
            $locked = LearningGrant::query()->where('user_id', $learner->id)->whereKey($grantId)->lockForUpdate()->first();
            $grant = $locked === null ? null : $this->access->active($learner, $grantId);
            if ($grant === null) {
                $this->invalid();
            }
            $version = LearningAssessmentVersion::query()->where('organization_id', $grant->organization_id)->where('release_id', $grant->release_id)->whereKey($versionId)->first();
            $locale = strtolower($locale);
            if ($version === null || ! isset($version->definition['titles'][$locale]) || ! $this->player->permitsLesson($learner, $grantId, $version->lesson_node_id, $locale)) {
                $this->invalid();
            }
            $query = LearningAttempt::query()->where('organization_id', $grant->organization_id)->where('grant_id', $grantId)->where('version_id', $versionId);
            $latest = (clone $query)->orderByDesc('attempt_no')->first();
            if ($latest !== null && $latest->state === 'started' && ($latest->deadline_at === null || $latest->deadline_at > now())) {
                return $latest;
            }
            if ($latest !== null && ($latest->state === 'pending_marking' || ($latest->state === 'graded' && $latest->released_at === null))) {
                $this->invalid('Wait for the assessment grade before starting another attempt.');
            }
            $next = ($latest === null ? 0 : $latest->attempt_no) + 1;
            if ($next > $version->definition['max_attempts']) {
                $this->invalid('No assessment attempts remain.');
            }
            if ($latest !== null && $latest->state === 'started') {
                $latest->update(['state' => 'expired']);
            }
            $now = now();
            $limit = $version->definition['time_limit_minutes'];
            $deadline = $limit === null ? null : $now->copy()->addMinutes($limit);
            if ($grant->ends_at !== null && ($deadline === null || $grant->ends_at < $deadline)) {
                $deadline = $grant->ends_at;
            }

            return LearningAttempt::query()->create(['organization_id' => $grant->organization_id, 'grant_id' => $grantId, 'release_id' => $grant->release_id, 'version_id' => $versionId, 'user_id' => $learner->id, 'attempt_no' => $next, 'locale' => $locale, 'state' => 'started', 'started_at' => $now, 'deadline_at' => $deadline]);
        });
    }

    private function invalid(string $message = 'This assessment is not available.'): never
    {
        throw ValidationException::withMessages(['assessment' => __($message)]);
    }
}
