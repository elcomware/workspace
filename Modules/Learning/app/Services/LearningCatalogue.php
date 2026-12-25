<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LearningCatalogue
{
    /** @return array<string,mixed> */
    public function load(Organization $organization, string $locale, string $search, string $kind, string $delivery, string $language, string $status, int $page, int $perPage): array
    {
        $org = $organization->id;
        $base = '/work/'.$organization->slug.'/learning';
        $latest = DB::table('learning_curriculum_releases')->where('organization_id', $org)->selectRaw('root_node_id, MAX(id) AS release_id')->groupBy('root_node_id');
        $roots = DB::table('learning_curriculum_nodes as n')->leftJoinSub($latest, 'latest', fn ($j) => $j->on(DB::raw('COALESCE(n.parent_id,n.id)'), '=', 'latest.root_node_id'))->leftJoin('learning_curriculum_releases as lr', fn ($j) => $j->on('latest.release_id', 'lr.id')->on('n.organization_id', 'lr.organization_id'))->where('n.organization_id', $org)->whereIn('n.kind', ['programme', 'course']);
        $publishedCourses = $this->published((clone $roots)->where('n.kind', 'course'), true)->count();
        $query = (clone $roots)->leftJoin('learning_curriculum_translations as t', fn ($j) => $j->on('n.organization_id', 't.organization_id')->on('n.id', 't.node_id')->where('t.locale', $locale))->leftJoin('learning_curriculum_translations as s', fn ($j) => $j->on('n.organization_id', 's.organization_id')->on('n.id', 's.node_id')->on('n.source_locale', 's.locale'));
        if ($kind !== 'all') {
            $query->where('n.kind', $kind);
        }
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(t.title) like ? escape '!'", [$pattern])->orWhereRaw("lower(s.title) like ? escape '!'", [$pattern]));
        }
        if ($language !== 'all') {
            $query->whereExists(DB::table('learning_curriculum_translations as l')->whereColumn('l.organization_id', 'n.organization_id')->whereColumn('l.node_id', 'n.id')->where('l.locale', $language)->selectRaw('1'));
        }
        if ($delivery !== 'all') {
            $query->whereExists(DB::table('learning_offerings as o')->join('learning_curriculum_nodes as oc', fn ($j) => $j->on('o.organization_id', 'oc.organization_id')->on('o.course_node_id', 'oc.id'))->where('o.organization_id', $org)->where('o.mode', $delivery)->where(fn ($q) => $q->whereColumn('oc.id', 'n.id')->orWhereColumn('oc.parent_id', 'n.id'))->selectRaw('1'));
        }
        if ($status !== 'all') {
            $this->published($query, $status === 'published');
        }
        $query->select(['n.id', 'n.parent_id', 'n.kind', 'n.source_locale', 't.title', 't.state', 's.title as source_title', 't.notes', 's.notes as source_notes', 'lr.id as release_id', 'lr.locales']);
        if (DB::getDriverName() === 'pgsql') {
            $query->selectRaw("CASE WHEN EXISTS (SELECT 1 FROM json_array_elements(lr.snapshot) AS e WHERE (e->>'id')::bigint = n.id) THEN 1 ELSE 0 END AS published");
        } else {
            $query->selectRaw("CASE WHEN EXISTS (SELECT 1 FROM json_each(lr.snapshot) AS e WHERE json_extract(e.value, '$.id') = n.id) THEN 1 ELSE 0 END AS published");
        }
        $list = $query->orderBy('n.kind')->orderBy('n.id')->paginate($perPage, ['*'], 'page', $page);
        $ids = collect($list->items())->pluck('id')->all();
        $releaseIds = collect($list->items())->pluck('release_id')->filter()->unique()->all();
        $covers = DB::table('learning_release_covers')->where('organization_id', $org)->whereIn('release_id', $releaseIds)->whereIn('node_id', $ids)->get(['release_id', 'node_id', 'locale'])->groupBy('node_id');
        $structure = DB::table('learning_curriculum_nodes as l')->join('learning_curriculum_nodes as u', fn ($j) => $j->on('l.organization_id', 'u.organization_id')->on('l.parent_id', 'u.id'))->join('learning_curriculum_nodes as m', fn ($j) => $j->on('u.organization_id', 'm.organization_id')->on('u.parent_id', 'm.id'))->join('learning_curriculum_nodes as c', fn ($j) => $j->on('m.organization_id', 'c.organization_id')->on('m.parent_id', 'c.id'))->leftJoin('learning_curriculum_translations as t', fn ($j) => $j->on('l.organization_id', 't.organization_id')->on('l.id', 't.node_id')->where('t.locale', $locale))->where('l.organization_id', $org)->where('l.kind', 'lesson')->where(fn ($q) => $q->whereIn('c.id', $ids)->orWhereIn('c.parent_id', $ids))->selectRaw("c.id, c.parent_id, COUNT(*) AS lessons, SUM(CASE WHEN t.state = 'reviewed' THEN 1 ELSE 0 END) AS reviewed")->groupBy('c.id', 'c.parent_id')->get();
        $grants = DB::table('learning_grants')->where('organization_id', $org)->selectRaw('offering_id, COUNT(*) AS total')->groupBy('offering_id');
        $offerings = DB::table('learning_offerings as o')->join('learning_curriculum_nodes as c', fn ($j) => $j->on('o.organization_id', 'c.organization_id')->on('o.course_node_id', 'c.id'))->leftJoinSub($grants, 'g', 'o.id', '=', 'g.offering_id')->where('o.organization_id', $org)->where(fn ($q) => $q->whereIn('c.id', $ids)->orWhereIn('c.parent_id', $ids))->selectRaw('c.id, c.parent_id, o.mode, COALESCE(SUM(g.total),0) AS enrolled')->groupBy('c.id', 'c.parent_id', 'o.mode')->get();
        $rows = collect($list->items())->map(function ($row) use ($structure, $offerings, $covers, $base, $locale) {
            $lessons = $structure->filter(fn ($r) => $r->id === $row->id || $r->parent_id === $row->id);
            $delivery = $offerings->filter(fn ($r) => $r->id === $row->id || $r->parent_id === $row->id);
            $available = (bool) $row->published && $row->locales !== null ? json_decode($row->locales, true, 512, JSON_THROW_ON_ERROR) : [];
            $cover = $covers->get($row->id, collect())->firstWhere('locale', $locale) ?? $covers->get($row->id, collect())->firstWhere('locale', $row->source_locale);
            $notes = trim(preg_replace('/\s+/u', ' ', strip_tags($row->notes ?? $row->source_notes ?? '')) ?? '');

            return ['id' => (int) $row->id, 'rootId' => (int) ($row->parent_id ?? $row->id), 'kind' => $row->kind, 'title' => $row->title ?? $row->source_title, 'state' => $row->state, 'published' => (bool) $row->published, 'description' => mb_strimwidth($notes, 0, 150, '…'), 'locales' => $available, 'lessons' => (int) $lessons->sum('lessons'), 'reviewed' => (int) $lessons->sum('reviewed'), 'enrolments' => (int) $delivery->sum('enrolled'), 'modes' => $delivery->pluck('mode')->unique()->values()->all(), 'coverUrl' => $cover === null || ! $row->published ? null : $base.'/releases/'.$cover->release_id.'/cover/'.$cover->node_id.'?locale='.rawurlencode($cover->locale)];
        })->all();
        $now = now();
        $active = DB::table('learning_grants')->where('organization_id', $org)->where('state', 'active')->where('starts_at', '<=', $now)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))->distinct()->count('user_id');
        $cohorts = DB::table('learning_offerings')->where('organization_id', $org)->where('state', 'open')->where('mode', 'cohort')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->count();
        $awaiting = DB::table('learning_attempts')->where('organization_id', $org)->where(fn ($q) => $q->where('state', 'pending_marking')->orWhere(fn ($q) => $q->where('state', 'graded')->whereNull('released_at')))->count();
        $next = DB::table('learning_sessions as s')->join('learning_offerings as o', fn ($j) => $j->on('s.organization_id', 'o.organization_id')->on('s.offering_id', 'o.id'))->leftJoin('learning_release_covers as cv', fn ($j) => $j->on('o.organization_id', 'cv.organization_id')->on('o.release_id', 'cv.release_id')->on('o.course_node_id', 'cv.node_id')->on('o.locale', 'cv.locale'))->where('s.organization_id', $org)->where('s.state', 'scheduled')->where('s.starts_at', '>=', $now)->orderBy('s.starts_at')->orderBy('s.id')->first(['s.id', 's.offering_id', 's.titles', 's.starts_at', 's.timezone', 'o.title', 'o.locale', 'o.release_id', 'o.course_node_id', 'cv.asset_id']);
        $nextSession = $next === null ? null : ['id' => (int) $next->id, 'offeringId' => (int) $next->offering_id, 'title' => json_decode($next->titles, true, 512, JSON_THROW_ON_ERROR)[$locale] ?? json_decode($next->titles, true, 512, JSON_THROW_ON_ERROR)[$next->locale], 'course' => $next->title, 'startsAt' => Carbon::parse($next->starts_at)->utc()->toIso8601String(), 'coverUrl' => $next->asset_id === null ? null : $base.'/releases/'.$next->release_id.'/cover/'.$next->course_node_id.'?locale='.rawurlencode($next->locale)];
        $languages = DB::table('learning_curriculum_translations')->where('organization_id', $org)->distinct()->orderBy('locale')->pluck('locale')->all();

        return ['rows' => $rows, 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage(), 'perPage' => $perPage, 'metrics' => ['activeLearners' => $active, 'publishedCourses' => $publishedCourses, 'cohorts' => $cohorts, 'awaiting' => $awaiting], 'next' => $nextSession, 'languages' => array_values(array_unique(['en', 'fr', ...$languages, $locale])), 'filters' => ['kind' => $kind, 'delivery' => $delivery, 'language' => $language, 'status' => $status]];
    }

    private function published(Builder $query, bool $published): Builder
    {
        if (DB::getDriverName() === 'pgsql') {
            return $published ? $query->whereRaw("EXISTS (SELECT 1 FROM json_array_elements(lr.snapshot) AS e WHERE (e->>'id')::bigint = n.id)") : $query->whereRaw("NOT EXISTS (SELECT 1 FROM json_array_elements(lr.snapshot) AS e WHERE (e->>'id')::bigint = n.id)");
        }

        return $published ? $query->whereRaw("EXISTS (SELECT 1 FROM json_each(lr.snapshot) AS e WHERE json_extract(e.value, '$.id') = n.id)") : $query->whereRaw("NOT EXISTS (SELECT 1 FROM json_each(lr.snapshot) AS e WHERE json_extract(e.value, '$.id') = n.id)");
    }
}
