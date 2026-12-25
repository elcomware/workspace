<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumNode;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\CurriculumTranslation;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\LearningMediaResources;
use Modules\Learning\Services\LessonAccessPolicy;

final readonly class PublishCurriculumRelease
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private LearningMediaResources $media) {}

    /** @param list<string> $locales */
    public function handle(Organization $organization, Membership $actor, int $rootId, array $locales, int $expectedRevision): CurriculumRelease
    {
        return DB::transaction(function () use ($organization, $actor, $rootId, $locales, $expectedRevision): CurriculumRelease {
            $actor = $this->authority->lock($organization, $actor);
            $root = $this->authority->node($organization, $rootId);
            if (! in_array($root->kind, ['programme', 'course'], true) || $locales === [] || count($locales) > CurriculumAuthority::MAX_LOCALES) {
                $this->authority->invalid('curriculum', 'Choose a programme or course and its reviewed languages.');
            }
            $locales = array_values(array_unique(array_map($this->authority->locale(...), $locales)));
            sort($locales);
            $latest = (int) CurriculumRelease::query()->where('organization_id', $organization->id)->where('root_node_id', $rootId)->max('revision');
            if ($latest !== $expectedRevision) {
                $this->authority->invalid('revision', 'A newer release exists. Reload before publishing.');
            }

            $nodes = $this->subtree($organization, $root);
            $ids = array_map(fn (CurriculumNode $node): int => $node->id, $nodes);
            $sourceLocales = array_map(fn (CurriculumNode $node): string => $node->source_locale, $nodes);
            $requiredLocales = array_values(array_unique([...$locales, ...$sourceLocales]));
            $translations = CurriculumTranslation::query()->where('organization_id', $organization->id)->whereIn('node_id', $ids)->whereIn('locale', $requiredLocales);
            $size = (clone $translations)->selectRaw('COALESCE(SUM(LENGTH(title) + LENGTH(notes) + COALESCE(LENGTH(CAST(content AS TEXT)), 0)), 0) AS total')->value('total');
            if ((int) $size > 500000) {
                $this->authority->invalid('curriculum', 'This release exceeds the content limit.');
            }
            $byNode = [];
            foreach ($translations->get() as $translation) {
                $byNode[$translation->node_id][$translation->locale] = $translation;
            }

            $snapshot = [];
            $nativeResources = [];
            $covers = [];
            foreach ($nodes as $node) {
                $source = $byNode[$node->id][$node->source_locale] ?? null;
                if ($source === null || $source->state !== 'reviewed') {
                    $this->authority->invalid('locale', 'Review all source content before publishing.');
                }
                $versions = [];
                foreach ($locales as $locale) {
                    $translation = $byNode[$node->id][$locale] ?? null;
                    if ($translation === null || $translation->state !== 'reviewed' || $translation->source_revision !== $source->revision) {
                        $this->authority->invalid('locale', 'Every selected language needs reviewed, current content.');
                    }
                    $versions[$locale] = [
                        'revision' => $translation->revision,
                        'source_revision' => $translation->source_revision,
                        'title' => $translation->title,
                        'notes' => $translation->notes,
                    ];
                    if ($translation->content !== null) {
                        $versions[$locale]['content'] = $translation->content;
                        if (isset($translation->content['cover'])) {
                            $cover = $translation->content['cover'];
                            $nativeResources[$cover['version_id']] = $cover;
                            $covers[] = ['organization_id' => $organization->id, 'node_id' => $node->id, 'locale' => $locale, 'asset_id' => $cover['asset_id']];
                        }
                        foreach ($translation->content['native_resources'] ?? [] as $resource) {
                            $nativeResources[$resource['version_id']] = $resource;
                        }
                    }
                }
                $entry = [
                    'id' => $node->id, 'parent_id' => $node->id === $rootId ? null : $node->parent_id,
                    'kind' => $node->kind, 'position' => $node->position,
                    'source_locale' => $node->source_locale, 'translations' => $versions,
                ];
                if ($node->kind === 'lesson') {
                    $entry['access'] = LessonAccessPolicy::source($source->content ?? []);
                }
                $snapshot[] = $entry;
            }

            LessonAccessPolicy::validateRelease($snapshot);
            if (count($nativeResources) > 100) {
                $this->authority->invalid('curriculum', 'This release exceeds the native resource limit.');
            }
            $this->media->checkAssets($organization->id, array_values($nativeResources));
            $release = CurriculumRelease::query()->create([
                'organization_id' => $organization->id, 'root_node_id' => $rootId,
                'revision' => $latest + 1, 'locales' => $locales, 'snapshot' => $snapshot,
            ]);
            if ($covers !== []) {
                DB::table('learning_release_covers')->insert(array_map(fn ($cover) => $cover + ['release_id' => $release->id], $covers));
            }
            if ($nativeResources !== []) {
                $this->media->attach($actor, 'learning_curriculum_release', $release->id, array_values($nativeResources));
            }
            $this->audit->record($organization, $actor, 'learning.curriculum_released', 'learning_curriculum_release', $release->id, ['revision' => $release->revision, 'root_id' => $rootId]);

            return $release;
        });
    }

    /** @return list<CurriculumNode> */
    private function subtree(Organization $organization, CurriculumNode $root): array
    {
        $nodes = [$root];
        $level = [$root->id];
        $hasLesson = false;
        for ($depth = 0; $depth < 5 && $level !== []; $depth++) {
            $remaining = CurriculumAuthority::MAX_NODES - count($nodes);
            $children = CurriculumNode::query()->where('organization_id', $organization->id)->whereIn('parent_id', $level)
                ->orderBy('parent_id')->orderBy('position')->orderBy('id')->limit($remaining + 1)->get();
            if ($children->count() > $remaining) {
                $this->authority->invalid('curriculum', 'This release exceeds the curriculum item limit.');
            }
            $level = [];
            foreach ($children as $child) {
                $nodes[] = $child;
                $level[] = $child->id;
                $hasLesson = $hasLesson || $child->kind === 'lesson';
            }
        }
        if ($level !== [] || ! $hasLesson) {
            $this->authority->invalid('curriculum', 'Add at least one lesson in a valid curriculum before publishing.');
        }

        return $nodes;
    }
}
