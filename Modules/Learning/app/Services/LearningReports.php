<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LearningReports
{
    /** @return array<string,mixed> */
    public function load(Organization $organization, int $days, ?int $course, ?int $cohort, string $locale, int $page, int $perPage): array
    {
        $org = $organization->id;
        $now = now();
        $since = $now->subDays($days - 1)->startOfDay();
        $all = DB::table('learning_offerings')->where('organization_id', $org);
        $courses = (clone $all)->selectRaw('course_node_id AS id, MIN(title) AS title')->groupBy('course_node_id')->orderBy('title')->limit(200)->get();
        $cohortOptions = (clone $all)->where('mode', 'cohort')->when($course !== null, fn ($q) => $q->where('course_node_id', $course))->orderByDesc('id')->limit(200)->get(['id', 'title']);
        $locales = (clone $all)->distinct()->orderBy('locale')->pluck('locale');
        $scope = (clone $all)->when($course !== null, fn ($q) => $q->where('course_node_id', $course))->when($cohort !== null, fn ($q) => $q->where('id', $cohort)->where('mode', 'cohort'))->when($locale !== 'all', fn ($q) => $q->where('locale', $locale));
        $ids = (clone $scope)->select('id');
        $grants = DB::table('learning_grants as g')->where('g.organization_id', $org)->whereIn('g.offering_id', $ids);
        $enrolled = (clone $grants)->whereBetween('g.created_at', [$since, $now]);
        // Unique completion records and EXISTS for progress avoid multiplying an enrolment.
        $status = (clone $enrolled)->leftJoin('learning_completion_records as c', fn ($j) => $j->on('g.organization_id', 'c.organization_id')->on('g.id', 'c.grant_id')->where('c.recorded_at', '<=', $now))
            ->selectRaw("g.offering_id, CASE WHEN c.id IS NOT NULL THEN 'completed' WHEN EXISTS (SELECT 1 FROM learning_progress p WHERE p.organization_id = g.organization_id AND p.grant_id = g.id AND p.completed_at <= ?) OR EXISTS (SELECT 1 FROM learning_attempts a WHERE a.organization_id = g.organization_id AND a.grant_id = g.id AND a.started_at <= ?) THEN 'in_progress' ELSE 'not_started' END AS activity", [$now, $now]);
        $counts = DB::query()->fromSub($status, 'status')->selectRaw("offering_id, COUNT(*) AS enrolled, SUM(CASE WHEN activity = 'completed' THEN 1 ELSE 0 END) AS completed, SUM(CASE WHEN activity = 'in_progress' THEN 1 ELSE 0 END) AS progressing")->groupBy('offering_id');
        $summary = DB::query()->fromSub(clone $counts, 'counts')->selectRaw('COALESCE(SUM(enrolled),0) AS enrolled, COALESCE(SUM(completed),0) AS completed, COALESCE(SUM(progressing),0) AS progressing')->first();
        $courseRows = DB::query()->fromSub(clone $counts, 'counts')->join('learning_offerings as o', 'o.id', '=', 'counts.offering_id')->where('o.organization_id', $org)->selectRaw('o.course_node_id, o.locale, MIN(o.title) AS title, SUM(counts.enrolled) AS enrolled, SUM(counts.completed) AS completed, SUM(counts.progressing) AS progressing')->groupBy('o.course_node_id', 'o.locale')->orderByDesc('enrolled')->orderBy('o.course_node_id')->orderBy('o.locale')->limit(3)->get()->map(fn ($r) => ['title' => $r->title, 'locale' => $r->locale] + $this->breakdown((int) $r->enrolled, (int) $r->completed, (int) $r->progressing))->all();

        // Current attention is independent of the enrolment period.
        $expiry = (clone $grants)->where('g.state', 'active')->where('g.starts_at', '<=', $now)->where('g.ends_at', '>', $now)->where('g.ends_at', '<=', $now->addDays(14));
        $expiring = (clone $expiry)->count();
        $expiryRows = $expiry->join('users as u', 'g.user_id', '=', 'u.id')->join('learning_offerings as o', 'g.offering_id', '=', 'o.id')->orderBy('g.ends_at')->orderBy('g.id')->limit(4)->get(['g.id', 'u.name', 'o.title', 'g.ends_at'])->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'title' => $r->title, 'endsAt' => Carbon::parse($r->ends_at)->toIso8601String()])->all();

        $attempts = DB::table('learning_attempts as a')->join('learning_grants as g', fn ($j) => $j->on('a.organization_id', 'g.organization_id')->on('a.grant_id', 'g.id'))->where('a.organization_id', $org)->whereIn('g.offering_id', $ids);
        $awaiting = (clone $attempts)->where('a.state', 'pending_marking')->count();
        $released = (clone $attempts)->where('a.state', 'graded')->whereBetween('a.released_at', [$since, $now]);
        $revision = DB::table('learning_grade_corrections')->where('organization_id', $org)->selectRaw('attempt_id, MAX(revision) AS revision')->groupBy('attempt_id');
        $grades = $released->leftJoinSub($revision, 'r', 'a.id', '=', 'r.attempt_id')->leftJoin('learning_grade_corrections as c', fn ($j) => $j->on('a.organization_id', 'c.organization_id')->on('a.id', 'c.attempt_id')->on('r.revision', 'c.revision'))->selectRaw('g.offering_id, a.version_id, a.locale, COALESCE(c.score, a.score) AS score, CASE WHEN c.id IS NULL THEN a.passed ELSE c.passed END AS passed');
        // Grouping JSON is not portable in PostgreSQL; group the immutable ID first, then read the definition.
        $assessmentCounts = DB::query()->fromSub(clone $grades, 'grades')->join('learning_offerings as o', 'grades.offering_id', '=', 'o.id')->where('o.organization_id', $org)
            ->selectRaw('grades.version_id, grades.locale, o.course_node_id, MIN(o.title) AS course, COUNT(*) AS attempts, AVG(grades.score) AS average, COUNT(grades.passed) AS measured, SUM(CASE WHEN grades.passed = true THEN 1 ELSE 0 END) AS passed')->groupBy('grades.version_id', 'grades.locale', 'o.course_node_id');
        $assessmentRows = DB::query()->fromSub($assessmentCounts, 'ac')->join('learning_assessment_versions as v', 'ac.version_id', '=', 'v.id')->where('v.organization_id', $org)->orderByDesc('ac.attempts')->orderBy('ac.version_id')->orderBy('ac.locale')->orderBy('ac.course_node_id')->limit(8)->get(['ac.*', 'v.definition'])->map(function ($r) {
            $definition = json_decode($r->definition, true, 512, JSON_THROW_ON_ERROR);

            return ['title' => $definition['titles'][$r->locale], 'course' => $r->course, 'attempts' => (int) $r->attempts, 'average' => $r->average === null ? null : round((float) $r->average / 100, 1), 'passRate' => $this->rate((int) $r->passed, (int) $r->measured)];
        })->all();

        $latest = DB::table('learning_session_attendance')->where('organization_id', $org)->whereIn('offering_id', $ids)->selectRaw('session_id, grant_id, MAX(revision) AS revision')->groupBy('session_id', 'grant_id');
        $attendance = DB::table('learning_session_attendance as a')->joinSub($latest, 'latest', fn ($j) => $j->on('a.session_id', 'latest.session_id')->on('a.grant_id', 'latest.grant_id')->on('a.revision', 'latest.revision'))->join('learning_sessions as s', fn ($j) => $j->on('a.organization_id', 's.organization_id')->on('a.session_id', 's.id'))
            ->where('a.organization_id', $org)->where('s.state', 'scheduled')->whereBetween('s.starts_at', [$since, $now])->whereIn('a.status', ['attended', 'absent']);
        $attendanceCounts = (clone $attendance)->selectRaw("a.offering_id, COUNT(*) AS observed, SUM(CASE WHEN a.status = 'attended' THEN 1 ELSE 0 END) AS attended")->groupBy('a.offering_id');
        $facilitators = DB::table('learning_facilitators as f')->join('memberships as m', fn ($j) => $j->on('f.organization_id', 'm.organization_id')->on('f.membership_id', 'm.id'))->where('f.organization_id', $org)->where('f.active', true)->where('m.status', 'active')->selectRaw('f.offering_id, COUNT(*) AS facilitator_count')->groupBy('f.offering_id');
        $evidence = DB::query()->fromSub($grades, 'grades')->selectRaw('offering_id, COUNT(*) AS attempts')->groupBy('offering_id');
        $rows = DB::table('learning_offerings as o')->where('o.organization_id', $org)->where('o.mode', 'cohort')->whereIn('o.id', $ids)
            ->leftJoinSub($counts, 'counts', 'o.id', '=', 'counts.offering_id')->leftJoinSub(clone $attendanceCounts, 'attendance', 'o.id', '=', 'attendance.offering_id')->leftJoinSub($facilitators, 'f', 'o.id', '=', 'f.offering_id')->leftJoinSub($evidence, 'e', 'o.id', '=', 'e.offering_id')
            ->selectRaw('o.id, o.title, o.locale, COALESCE(counts.enrolled,0) AS enrolled, COALESCE(counts.completed,0) AS completed, COALESCE(counts.progressing,0) AS progressing, COALESCE(attendance.observed,0) AS observed, COALESCE(attendance.attended,0) AS attended, COALESCE(f.facilitator_count,0) AS facilitators, COALESCE(e.attempts,0) AS attempts')->orderByDesc('enrolled')->orderBy('o.id')->paginate($perPage, ['*'], 'page', $page);
        $cohortRows = collect($rows->items())->map(fn ($r) => ['id' => (int) $r->id, 'title' => $r->title, 'locale' => $r->locale, 'facilitators' => (int) $r->facilitators, 'attendance' => $this->rate((int) $r->attended, (int) $r->observed), 'attendanceObservations' => (int) $r->observed, 'completion' => $this->rate((int) $r->completed, (int) $r->enrolled), 'attempts' => (int) $r->attempts] + $this->breakdown((int) $r->enrolled, (int) $r->completed, (int) $r->progressing))->all();
        $top = (clone $attendanceCounts)->orderByDesc('observed')->orderBy('a.offering_id')->limit(3)->pluck('offering_id');
        $titles = DB::table('learning_offerings')->where('organization_id', $org)->whereIn('id', $top)->pluck('title', 'id');
        $daily = (clone $attendance)->whereIn('a.offering_id', $top)->selectRaw("a.offering_id, s.local_day, COUNT(*) AS observed, SUM(CASE WHEN a.status = 'attended' THEN 1 ELSE 0 END) AS attended")->groupBy('a.offering_id', 's.local_day')->orderBy('s.local_day')->get();
        $series = $daily->groupBy('offering_id')->map(function ($days, $id) use ($titles) {
            $weeks = $days->groupBy(fn ($r) => Carbon::parse($r->local_day)->startOfWeek()->toDateString())->map(fn ($week, $date) => ['date' => $date, 'rate' => $this->rate((int) $week->sum('attended'), (int) $week->sum('observed')), 'observations' => (int) $week->sum('observed')])->values()->all();

            return ['id' => (int) $id, 'title' => $titles[$id], 'weeks' => $weeks];
        })->values()->all();

        return ['metrics' => ['enrolled' => (int) $summary->enrolled, 'completed' => (int) $summary->completed, 'awaiting' => $awaiting, 'expiring' => $expiring], 'breakdown' => $this->breakdown((int) $summary->enrolled, (int) $summary->completed, (int) $summary->progressing), 'courses' => $courseRows, 'assessments' => $assessmentRows, 'expiry' => $expiryRows, 'attendance' => $series, 'cohorts' => ['rows' => $cohortRows, 'total' => $rows->total(), 'page' => $rows->currentPage(), 'perPage' => $rows->perPage(), 'lastPage' => $rows->lastPage()], 'options' => ['courses' => $courses, 'cohorts' => $cohortOptions, 'locales' => $locales], 'filters' => ['days' => $days, 'course' => $course, 'cohort' => $cohort, 'locale' => $locale], 'since' => $since->toDateString(), 'asOf' => $now->toDateString()];
    }

    /** @return array{enrolled:int,completed:int,inProgress:int,notStarted:int} */
    private function breakdown(int $enrolled, int $completed, int $progressing): array
    {
        return ['enrolled' => $enrolled, 'completed' => $completed, 'inProgress' => $progressing, 'notStarted' => $enrolled - $completed - $progressing];
    }

    private function rate(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : round(100 * $numerator / $denominator, 1);
    }
}
