<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class ReleaseLearningGrade
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $attemptId): LearningAttempt
    {
        return DB::transaction(function () use ($organization, $actor, $attemptId): LearningAttempt {
            $actor = $this->authority->lock($organization, $actor);
            $attempt = LearningAttempt::query()->where('organization_id', $organization->id)->whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt === null || $attempt->state !== 'graded' || $attempt->score === null || $attempt->user_id === $actor->user_id) {
                $this->authority->invalid('assessment', 'This assessment grade is not available.');
            }
            if ($attempt->released_at === null) {
                $attempt->update(['released_at' => now()]);
                $this->audit->record($organization, $actor, 'learning.grade_released', 'learning_attempt', $attemptId, []);
            }

            return $attempt;
        });
    }
}
