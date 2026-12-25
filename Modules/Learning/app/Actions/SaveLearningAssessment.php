<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAssessment;
use Modules\Learning\Services\AssessmentAuthoring;
use Modules\Learning\Services\AssessmentScoring;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class SaveLearningAssessment
{
    public function __construct(private CurriculumAuthority $authority, private AssessmentAuthoring $authoring, private AssessmentScoring $scoring, private AuditTrail $audit) {}

    /** @param array<string,mixed> $definition */
    public function handle(Organization $organization, Membership $actor, int $releaseId, int $lessonId, ?int $assessmentId, int $expectedRevision, array $definition): LearningAssessment
    {
        return DB::transaction(function () use ($organization, $actor, $releaseId, $lessonId, $assessmentId, $expectedRevision, $definition): LearningAssessment {
            $actor = $this->authority->lock($organization, $actor);
            $release = $this->authoring->release($organization, $releaseId, $lessonId);
            $validated = $this->scoring->validate($definition, $release->locales, true);
            $assessment = $assessmentId === null ? null : LearningAssessment::query()->where('organization_id', $organization->id)->where('release_id', $releaseId)->where('lesson_node_id', $lessonId)->whereKey($assessmentId)->lockForUpdate()->first();
            if (($assessmentId !== null && $assessment === null) || ($assessment === null ? 0 : $assessment->revision) !== $expectedRevision || ($assessment !== null && $assessment->state !== 'draft')) {
                $this->authority->invalid('assessment', 'This assessment draft has changed or is published.');
            }
            if ($assessmentId === null && LearningAssessment::query()->where('organization_id', $organization->id)->where('release_id', $releaseId)->where('lesson_node_id', $lessonId)->count() >= 20) {
                $this->authority->invalid('assessment', 'This lesson has reached its assessment limit.');
            }
            $assessment ??= new LearningAssessment(['organization_id' => $organization->id, 'release_id' => $releaseId, 'lesson_node_id' => $lessonId, 'state' => 'draft']);
            $assessment->fill(['revision' => $expectedRevision + 1, 'title' => $validated['titles'][$release->locales[0]], 'kind' => $validated['kind'], 'definition' => $validated])->save();
            $this->audit->record($organization, $actor, 'learning.assessment_saved', 'learning_assessment', $assessment->id, ['revision' => $assessment->revision]);

            return $assessment;
        });
    }
}
