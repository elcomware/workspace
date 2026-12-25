<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumNode;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\CurriculumTranslation;

final readonly class CurriculumWorkspace
{
    public function __construct(private AuthorResourcePreview $previews) {}

    /** @return array<string, int> */
    public function overview(Organization $organization): array
    {
        $nodes = CurriculumNode::query()->where('organization_id', $organization->id);

        return [
            'roots' => (clone $nodes)->whereNull('parent_id')->count(),
            'lessons' => (clone $nodes)->where('kind', 'lesson')->count(),
            'released' => CurriculumRelease::query()->where('organization_id', $organization->id)->distinct()->count('root_node_id'),
            'review' => CurriculumTranslation::query()->where('organization_id', $organization->id)->where('state', 'needs_review')->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function selection(Organization $organization, ?int $rootId, ?int $selectedId, string $locale): array
    {
        if ($rootId === null) {
            abort_if($selectedId !== null, 404);

            return ['root' => null, 'selected' => null, 'tree' => [], 'releaseRevision' => 0, 'rootInfo' => null, 'locales' => ['en', 'fr']];
        }
        $root = CurriculumNode::query()->where('organization_id', $organization->id)->whereNull('parent_id')->whereKey($rootId)->firstOrFail();
        $nodes = collect([$root]);
        $level = [$root->id];
        for ($depth = 0; $depth < 4 && $level !== []; $depth++) {
            $children = CurriculumNode::query()->where('organization_id', $organization->id)->whereIn('parent_id', $level)
                ->orderBy('parent_id')->orderBy('position')->orderBy('id')->limit(CurriculumAuthority::MAX_NODES + 1 - $nodes->count())->get();
            abort_if($nodes->count() + $children->count() > CurriculumAuthority::MAX_NODES, 422, __('This release exceeds the curriculum item limit.'));
            $nodes = $nodes->concat($children);
            $level = $children->pluck('id')->all();
        }
        $selected = $nodes->firstWhere('id', $selectedId ?? $rootId);
        abort_if($selected === null, 404);
        $ids = $nodes->pluck('id')->all();
        $locales = CurriculumTranslation::query()->where('organization_id', $organization->id)->whereIn('node_id', $ids)->distinct()->orderBy('locale')->pluck('locale')->all();
        $byNode = CurriculumTranslation::query()->where('organization_id', $organization->id)->whereIn('node_id', $ids)->whereIn('locale', array_values(array_unique([$locale, ...$nodes->pluck('source_locale')->all()])))
            ->get(['node_id', 'locale', 'title', 'state'])->groupBy('node_id');
        $tree = $nodes->map(function (CurriculumNode $node) use ($byNode, $locale): array {
            $translations = $byNode->get($node->id, collect());
            $current = $translations->firstWhere('locale', $locale);
            $source = $translations->firstWhere('locale', $node->source_locale);

            return ['id' => $node->id, 'parentId' => $node->parent_id, 'kind' => $node->kind, 'title' => $current->title ?? $source?->title, 'state' => $current->state ?? 'missing'];
        })->values()->all();
        $selectedTranslations = CurriculumTranslation::query()->where('organization_id', $organization->id)->where('node_id', $selected->id);
        $translations = (clone $selectedTranslations)->whereIn('locale', [$locale, $selected->source_locale])->get();
        $show = static fn (?CurriculumTranslation $row): ?array => $row === null ? null : ['locale' => $row->locale, 'title' => $row->title, 'notes' => $row->notes, 'content' => $row->content, 'revision' => $row->revision, 'state' => $row->state];

        $release = CurriculumRelease::query()->where('organization_id', $organization->id)->where('root_node_id', $rootId)->orderByDesc('revision')->first(['id', 'revision']);
        $cover = $release === null ? null : DB::table('learning_release_covers')->where('organization_id', $organization->id)->where('release_id', $release->id)->where('node_id', $root->id)->whereIn('locale', [$locale, $root->source_locale])->get()->sortBy(fn ($c) => $c->locale === $locale ? 0 : 1)->first();
        $rootTranslation = $byNode->get($root->id, collect());
        $rootInfo = ['title' => $rootTranslation->firstWhere('locale', $locale)->title ?? $rootTranslation->firstWhere('locale', $root->source_locale)?->title, 'kind' => $root->kind, 'modules' => $nodes->where('kind', 'module')->count(), 'lessons' => $nodes->where('kind', 'lesson')->count(), 'coverUrl' => $cover === null ? null : '/work/'.$organization->slug.'/learning/releases/'.$cover->release_id.'/cover/'.$cover->node_id.'?locale='.rawurlencode($cover->locale)];

        return [
            'rootInfo' => $rootInfo,
            'root' => $root->id, 'tree' => $tree, 'locales' => array_values(array_unique(['en', 'fr', ...$locales, $locale])),
            'selected' => [
                'id' => $selected->id, 'kind' => $selected->kind, 'sourceLocale' => $selected->source_locale,
                'translation' => $show($translations->firstWhere('locale', $locale)),
                'source' => $show($translations->firstWhere('locale', $selected->source_locale)),
                'previewResources' => $this->previews->list($organization, $translations->firstWhere('locale', $locale)),
                'sourcePreviewResources' => $locale === $selected->source_locale ? [] : $this->previews->list($organization, $translations->firstWhere('locale', $selected->source_locale)),
                'statuses' => $selectedTranslations->get(['locale', 'state'])->map(fn ($row) => ['locale' => $row->locale, 'state' => $row->state])->values()->all(),
            ],
            'releaseRevision' => $release->revision ?? 0,
        ];
    }
}
