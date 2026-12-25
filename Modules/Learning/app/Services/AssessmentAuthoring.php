<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningOffering;

final readonly class AssessmentAuthoring
{
    public function __construct(private CurriculumAuthority $authority) {}

    public function release(Organization $organization, int $releaseId, int $lessonId): CurriculumRelease
    {
        $release = CurriculumRelease::query()->where('organization_id', $organization->id)->whereKey($releaseId)->first();
        if ($release === null || collect($release->snapshot)->first(fn ($node) => $node['id'] === $lessonId && $node['kind'] === 'lesson') === null) {
            $this->authority->invalid('assessment', 'Choose a lesson from a reviewed release.');
        }
        if (LearningOffering::query()->where('organization_id', $organization->id)->where('release_id', $releaseId)->where('state', '!=', 'draft')->exists()) {
            $this->authority->invalid('assessment', 'An offering is already open for this release. Create a new release for assessment changes.');
        }

        return $release;
    }
}
