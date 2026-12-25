<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAssessment;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Services\AssessmentAuthoring;
use Modules\Learning\Services\AssessmentScoring;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class PublishLearningAssessment
{
    public function __construct(private CurriculumAuthority $authority, private AssessmentAuthoring $authoring, private AssessmentScoring $scoring, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $assessmentId, int $revision): LearningAssessmentVersion
    {
        return DB::transaction(function () use ($organization, $actor, $assessmentId, $revision): LearningAssessmentVersion {
            $actor = $this->authority->lock($organization, $actor);
            $assessment = LearningAssessment::query()->where('organization_id', $organization->id)->whereKey($assessmentId)->lockForUpdate()->first();
            if ($assessment === null || $assessment->state !== 'draft' || $assessment->revision !== $revision) {
                $this->authority->invalid('assessment', 'This assessment draft has changed or is published.');
            }
            $release = $this->authoring->release($organization, $assessment->release_id, $assessment->lesson_node_id);
            $version = LearningAssessmentVersion::query()->create(['organization_id' => $organization->id, 'assessment_id' => $assessmentId, 'release_id' => $release->id, 'lesson_node_id' => $assessment->lesson_node_id, 'revision' => $revision, 'definition' => $this->scoring->validate($assessment->definition, $release->locales)]);
            $assessment->update(['state' => 'published']);
            $this->audit->record($organization, $actor, 'learning.assessment_published', 'learning_assessment', $assessmentId, ['version_id' => $version->id, 'revision' => $revision]);

            return $version;
        });
    }
}
