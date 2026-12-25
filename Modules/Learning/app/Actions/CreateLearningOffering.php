<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class CreateLearningOffering
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $releaseId, int $nodeId, string $locale, string $mode, ?int $capacity, ?DateTimeInterface $starts, ?DateTimeInterface $ends): LearningOffering
    {
        return DB::transaction(function () use ($organization, $actor, $releaseId, $nodeId, $locale, $mode, $capacity, $starts, $ends): LearningOffering {
            $actor = $this->authority->lock($organization, $actor);
            $locale = $this->authority->locale($locale);
            $release = CurriculumRelease::query()->where('organization_id', $organization->id)->whereKey($releaseId)->first();
            if ($release === null || ! in_array($locale, $release->locales, true)) {
                $this->authority->invalid('release', 'Choose a reviewed release and language.');
            }
            $selected = collect($release->snapshot)->firstWhere('id', $nodeId);
            if ($selected === null || ! in_array($selected['kind'], ['course', 'programme'], true)) {
                $this->authority->invalid('course', 'Choose a course or programme in this release.');
            }
            $descendants = [$nodeId => true];
            $lessonCount = 0;
            foreach ($release->snapshot as $entry) {
                if ($entry['parent_id'] !== null && isset($descendants[$entry['parent_id']])) {
                    $descendants[$entry['id']] = true;
                    $lessonCount += $entry['kind'] === 'lesson' ? 1 : 0;
                }
            }
            if ($lessonCount === 0) {
                $this->authority->invalid('course', 'Choose a course or programme with a lesson.');
            }
            if (! in_array($mode, ['self_paced', 'cohort'], true) || ($capacity !== null && ($capacity < 1 || $capacity > 10000)) || ($starts !== null && $ends !== null && $starts >= $ends) || ($ends !== null && $ends <= now()) || ($mode === 'cohort' && ($capacity === null || $starts === null || $ends === null))) {
                $this->authority->invalid('offering', 'Set a valid mode, capacity and access period.');
            }
            $offering = LearningOffering::query()->create(['organization_id' => $organization->id, 'release_id' => $release->id, 'course_node_id' => $nodeId, 'public_key' => (string) Str::ulid(), 'locale' => $locale, 'title' => $selected['translations'][$locale]['title'], 'mode' => $mode, 'state' => 'draft', 'lesson_count' => $lessonCount, 'capacity' => $capacity, 'starts_at' => $starts, 'ends_at' => $ends]);
            $this->audit->record($organization, $actor, 'learning.offering_created', 'learning_offering', $offering->id, ['release_id' => $releaseId]);

            return $offering;
        });
    }
}
