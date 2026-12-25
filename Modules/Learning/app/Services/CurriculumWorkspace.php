<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumNode;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\CurriculumTranslation;

final readonly class CurriculumWorkspace
{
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
    public function catalogue(Organization $organization, string $locale, string $search, int $page): array
    {
        $query = DB::table('learning_curriculum_nodes as n')
            ->leftJoin('learning_curriculum_translations as t', fn ($join) => $join->on('n.organization_id', 't.organization_id')->on('n.id', 't.node_id')->where('t.locale', $locale))
            ->leftJoin('learning_curriculum_translations as s', fn ($join) => $join->on('n.organization_id', 's.organization_id')->on('n.id', 's.node_id')->on('n.source_locale', 's.locale'))
            ->where('n.organization_id', $organization->id)->whereNull('n.parent_id');
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(t.title) like ? escape '!'", [$pattern])->orWhereRaw("lower(s.title) like ? escape '!'", [$pattern]));
        }
        $list = $query->orderBy('n.position')->orderBy('n.id')->paginate(12, ['n.id', 'n.kind', 'n.source_locale', 't.title', 't.state', 's.title as source_title'], 'page', $page);

        return ['rows' => $list->items(), 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()];
    }

    /** @return array<string, mixed> */
    public function selection(Organization $organization, ?int $rootId, ?int $selectedId, string $locale): array
    {
        if ($rootId === null) {
            abort_if($selectedId !== null, 404);

            return ['root' => null, 'selected' => null, 'tree' => [], 'releaseRevision' => 0, 'locales' => ['en', 'fr']];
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

        return [
            'root' => $root->id, 'tree' => $tree, 'locales' => array_values(array_unique(['en', 'fr', ...$locales, $locale])),
            'selected' => [
                'id' => $selected->id, 'kind' => $selected->kind, 'sourceLocale' => $selected->source_locale,
                'translation' => $show($translations->firstWhere('locale', $locale)),
                'source' => $show($translations->firstWhere('locale', $selected->source_locale)),
                'statuses' => $selectedTranslations->get(['locale', 'state'])->map(fn ($row) => ['locale' => $row->locale, 'state' => $row->state])->values()->all(),
            ],
            'releaseRevision' => (int) CurriculumRelease::query()->where('organization_id', $organization->id)->where('root_node_id', $rootId)->max('revision'),
        ];
    }
}
