<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class LearningOverview
{
    public function __construct(private CurriculumWorkspace $curriculum) {}

    /** @return array<string,mixed> */
    public function load(Organization $organization, string $locale, string $search, string $kind, string $cohorts, int $page): array
    {
        $org = $organization->id;
        $now = now();
        $base = '/work/'.$organization->slug.'/learning';
        $offerings = DB::table('learning_offerings as o')->join('learning_curriculum_releases as r', fn ($j) => $j->on('o.organization_id', 'r.organization_id')->on('o.release_id', 'r.id'))->where('o.organization_id', $org);
        $live = (clone $offerings)->where('o.mode', 'cohort')->where('o.state', 'open')->where(fn ($q) => $q->whereNull('o.starts_at')->orWhere('o.starts_at', '<=', $now))->where(fn ($q) => $q->whereNull('o.ends_at')->orWhere('o.ends_at', '>', $now));
        $latest = DB::table('learning_curriculum_releases')->where('organization_id', $org)->selectRaw('root_node_id, MAX(id) AS release_id')->groupBy('root_node_id');
        $rootList = DB::table('learning_curriculum_nodes as n')
            ->leftJoin('learning_curriculum_translations as t', fn ($j) => $j->on('n.organization_id', 't.organization_id')->on('n.id', 't.node_id')->where('t.locale', $locale))
            ->leftJoin('learning_curriculum_translations as s', fn ($j) => $j->on('n.organization_id', 's.organization_id')->on('n.id', 's.node_id')->on('n.source_locale', 's.locale'))
            ->leftJoinSub($latest, 'latest', 'n.id', '=', 'latest.root_node_id')
            ->leftJoin('learning_curriculum_releases as lr', fn ($j) => $j->on('n.organization_id', 'lr.organization_id')->on('latest.release_id', 'lr.id'))
            ->where('n.organization_id', $org)->whereNull('n.parent_id');
        if ($kind !== 'all') {
            $rootList->where('n.kind', $kind);
        }
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $rootList->where(fn ($q) => $q->whereRaw("lower(t.title) like ? escape '!'", [$pattern])->orWhereRaw("lower(s.title) like ? escape '!'", [$pattern]));
        }
        if ($cohorts !== 'all') {
            $has = (clone $live)->selectRaw('1')->whereColumn('r.root_node_id', 'n.id');
            $cohorts === 'live' ? $rootList->whereExists($has) : $rootList->whereNotExists($has);
        }
        $roots = $rootList->orderByRaw('CASE WHEN latest.release_id IS NULL THEN 1 ELSE 0 END')->orderByDesc('latest.release_id')->orderBy('n.id')->paginate(3, ['n.id', 'n.kind', 'n.source_locale', 't.title', 's.title as source_title', 't.notes', 's.notes as source_notes', 'latest.release_id', 'lr.locales'], 'page', $page);
        $ids = collect($roots->items())->pluck('id')->all();
        $children = DB::table('learning_curriculum_nodes')->where('organization_id', $org)->whereIn('parent_id', $ids)->where('kind', 'course')->selectRaw('parent_id, COUNT(*) AS total')->groupBy('parent_id')->pluck('total', 'parent_id');
        $paths = DB::table('learning_curriculum_nodes as n')->leftJoin('learning_curriculum_translations as t', fn ($j) => $j->on('n.organization_id', 't.organization_id')->on('n.id', 't.node_id')->where('t.locale', $locale))->leftJoin('learning_curriculum_translations as s', fn ($j) => $j->on('n.organization_id', 's.organization_id')->on('n.id', 's.node_id')->on('n.source_locale', 's.locale'))->where('n.organization_id', $org)->whereIn('n.parent_id', $ids)->orderBy('n.parent_id')->orderBy('n.position')->orderBy('n.id')->get(['n.id', 'n.parent_id', 'n.kind', 't.title', 's.title as source_title'])->groupBy('parent_id');
        $liveCounts = (clone $live)->whereIn('r.root_node_id', $ids)->selectRaw('r.root_node_id AS root_id, COUNT(*) AS total')->groupBy('r.root_node_id')->pluck('total', 'root_id');
        $progress = DB::table('learning_progress')->where('organization_id', $org)->selectRaw('grant_id, COUNT(*) AS lessons')->groupBy('grant_id');
        $stats = (clone $offerings)->whereIn('r.root_node_id', $ids)->join('learning_grants as g', fn ($j) => $j->on('o.organization_id', 'g.organization_id')->on('o.id', 'g.offering_id'))
            ->leftJoinSub($progress, 'p', 'g.id', '=', 'p.grant_id')->leftJoin('learning_completion_policies as cp', fn ($j) => $j->on('o.organization_id', 'cp.organization_id')->on('o.id', 'cp.offering_id')->on('o.release_id', 'cp.release_id'))->leftJoin('learning_completion_records as c', fn ($j) => $j->on('g.organization_id', 'c.organization_id')->on('g.id', 'c.grant_id'))
            ->selectRaw('r.root_node_id AS root_id, COUNT(*) AS enrolments, COUNT(c.id) AS completed, SUM(CASE WHEN cp.frozen_at IS NOT NULL THEN 1 ELSE 0 END) AS completion_slots, SUM(o.lesson_count) AS lesson_slots, SUM(CASE WHEN o.lesson_count IS NULL THEN 1 ELSE 0 END) AS unknown_slots, SUM(CASE WHEN o.lesson_count IS NOT NULL THEN COALESCE(p.lessons, 0) ELSE 0 END) AS finished_lessons')->groupBy('r.root_node_id')->get()->keyBy('root_id');
        $releaseIds = collect($roots->items())->pluck('release_id')->filter()->all();
        $covers = DB::table('learning_release_covers')->where('organization_id', $org)->whereIn('release_id', $releaseIds)->whereIn('node_id', $ids)->get(['release_id', 'node_id', 'locale'])->groupBy('release_id');
        $cards = [];
        foreach ($roots->items() as $row) {
            $data = $stats->get($row->id);
            $available = $row->locales === null ? [] : json_decode($row->locales, true, 512, JSON_THROW_ON_ERROR);
            $cover = $covers->get($row->release_id, collect())->first(fn ($cover) => $cover->node_id === $row->id && $cover->locale === $locale) ?? $covers->get($row->release_id, collect())->first(fn ($cover) => $cover->node_id === $row->id && $cover->locale === $row->source_locale);
            $count = (int) ($data->enrolments ?? 0);
            $slots = (int) ($data->lesson_slots ?? 0);
            $notes = trim(preg_replace('/\s+/u', ' ', strip_tags($row->notes ?? $row->source_notes ?? '')) ?? '');
            $cards[] = [
                'id' => (int) $row->id, 'kind' => $row->kind, 'title' => $row->title ?? $row->source_title, 'description' => mb_strimwidth($notes, 0, 220, '…'), 'published' => $row->release_id !== null,
                'locales' => $available, 'courses' => $row->kind === 'course' ? 1 : (int) ($children[$row->id] ?? 0), 'enrolments' => $count, 'cohorts' => (int) ($liveCounts[$row->id] ?? 0),
                'progress' => $slots > 0 && (int) $data->unknown_slots === 0 ? min(100, (int) round(100 * (int) $data->finished_lessons / $slots)) : null,
                'completionRate' => (int) ($data->completion_slots ?? 0) > 0 ? (int) round(100 * (int) $data->completed / (int) $data->completion_slots) : null,
                'path' => $paths->get($row->id, collect())->take(12)->map(fn ($child) => ['id' => (int) $child->id, 'kind' => $child->kind, 'title' => $child->title ?? $child->source_title])->values()->all(),
                'coverUrl' => $cover === null ? null : $base.'/releases/'.$cover->release_id.'/cover/'.$cover->node_id.'?locale='.rawurlencode($cover->locale),
            ];
        }
        $queue = DB::table('learning_attempts as a')->join('learning_assessment_versions as v', fn ($j) => $j->on('a.organization_id', 'v.organization_id')->on('a.version_id', 'v.id'))->join('learning_assessments as d', fn ($j) => $j->on('v.organization_id', 'd.organization_id')->on('v.assessment_id', 'd.id'))->join('users as u', 'a.user_id', '=', 'u.id')->where('a.organization_id', $org)->where(fn ($q) => $q->where('a.state', 'pending_marking')->orWhere(fn ($q) => $q->where('a.state', 'graded')->whereNull('a.released_at')));
        $awaiting = (clone $queue)->count();
        $marking = $queue->orderBy('a.submitted_at')->orderBy('a.id')->limit(5)->get(['a.id', 'a.state', 'a.submitted_at', 'd.title', 'u.name'])->all();
        $sessions = DB::table('learning_sessions as s')->join('learning_offerings as o', fn ($j) => $j->on('s.organization_id', 'o.organization_id')->on('s.offering_id', 'o.id'))->leftJoin('learning_release_covers as cv', fn ($j) => $j->on('o.organization_id', 'cv.organization_id')->on('o.release_id', 'cv.release_id')->on('o.course_node_id', 'cv.node_id')->on('o.locale', 'cv.locale'))->where('s.organization_id', $org)->where('s.state', 'scheduled')->where('s.starts_at', '>=', $now)->orderBy('s.starts_at')->orderBy('s.id')->limit(4)->get(['s.id', 's.titles', 's.offering_id', 's.starts_at', 's.ends_at', 's.timezone', 'o.title as course', 'o.locale', 'o.release_id', 'o.course_node_id', 'cv.asset_id']);
        $next = $sessions->map(function ($row) use ($locale, $base) {
            $titles = json_decode($row->titles, true, 512, JSON_THROW_ON_ERROR);

            return ['id' => (int) $row->id, 'title' => $titles[$locale] ?? $titles[$row->locale], 'course' => $row->course, 'offeringId' => (int) $row->offering_id, 'startsAt' => Carbon::parse($row->starts_at)->utc()->toIso8601String(), 'endsAt' => Carbon::parse($row->ends_at)->utc()->toIso8601String(), 'timezone' => $row->timezone, 'coverUrl' => $row->asset_id === null ? null : $base.'/releases/'.$row->release_id.'/cover/'.$row->course_node_id.'?locale='.rawurlencode($row->locale)];
        })->all();
        $recent = DB::table('learning_completion_records')->where('organization_id', $org)->orderByDesc('recorded_at')->orderByDesc('id')->limit(5)->get(['grant_id', 'learner_name', 'course_title', 'recorded_at'])->all();
        $active = DB::table('learning_grants')->where('organization_id', $org)->where('state', 'active')->where('starts_at', '<=', $now)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))->distinct()->count('user_id');

        return $this->curriculum->overview($organization) + ['activeLearners' => $active, 'liveCohorts' => $live->count(), 'awaitingReview' => $awaiting, 'programmes' => ['rows' => $cards, 'total' => $roots->total(), 'page' => $roots->currentPage(), 'lastPage' => $roots->lastPage()], 'nextSessions' => $next, 'marking' => $marking, 'recent' => $recent, 'search' => $search, 'kind' => $kind, 'cohorts' => $cohorts];
    }
}
