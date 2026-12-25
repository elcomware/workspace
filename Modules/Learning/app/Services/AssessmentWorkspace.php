<?php

namespace Modules\Learning\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningAssessment;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningGradeCorrection;
use Modules\Learning\Models\LearningOffering;

final readonly class AssessmentWorkspace
{
    public function __construct(private AttemptEvidence $evidence) {}

    /** @return array<string,mixed> */
    public function author(Organization $org, ?int $root, ?int $lesson, ?int $assessmentId, int $page): array
    {
        $list = DB::table('learning_assessments')->where('organization_id', $org->id)->orderByDesc('id')->paginate(15, ['id', 'title', 'kind', 'state', 'revision'], 'page', $page);
        $selected = null;
        $creation = null;
        if ($assessmentId !== null) {
            $row = LearningAssessment::query()->where('organization_id', $org->id)->whereKey($assessmentId)->firstOrFail();
            $release = CurriculumRelease::query()->where('organization_id', $org->id)->whereKey($row->release_id)->firstOrFail();
            $selected = ['id' => $row->id, 'releaseId' => $row->release_id, 'lessonId' => $row->lesson_node_id, 'revision' => $row->revision, 'state' => $row->state, 'definition' => $row->definition, 'locales' => $release->locales];
        } elseif ($root !== null && $lesson !== null) {
            $release = CurriculumRelease::query()->where('organization_id', $org->id)->where('root_node_id', $root)->orderByDesc('revision')->firstOrFail();
            $node = collect($release->snapshot)->firstWhere('id', $lesson);
            abort_unless($node !== null && $node['kind'] === 'lesson', 404);
            $creation = ['releaseId' => $release->id, 'lessonId' => $lesson, 'locales' => $release->locales, 'title' => $node['translations'][$release->locales[0]]['title'], 'locked' => LearningOffering::query()->where('organization_id', $org->id)->where('release_id', $release->id)->where('state', '!=', 'draft')->exists()];
        }

        return ['assessments' => ['rows' => $list->items(), 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()], 'selected' => $selected, 'creation' => $creation];
    }

    /**
     * @param  array{search:string,status:string,locale:string,kind:string,offering:?int}  $filters
     * @return array<string,mixed>
     */
    public function marking(Organization $org, ?int $attemptId, int $page, ?Membership $scope = null, array $filters = ['search' => '', 'status' => '', 'locale' => '', 'kind' => '', 'offering' => null]): array
    {
        $list = DB::table('learning_attempts as a')->join('learning_assessment_versions as v', fn ($j) => $j->on('a.organization_id', 'v.organization_id')->on('a.version_id', 'v.id'))
            ->join('learning_assessments as d', fn ($j) => $j->on('v.organization_id', 'd.organization_id')->on('v.assessment_id', 'd.id'))
            ->join('learning_grants as ag', fn ($j) => $j->on('a.organization_id', 'ag.organization_id')->on('a.grant_id', 'ag.id'))
            ->join('learning_offerings as o', fn ($j) => $j->on('ag.organization_id', 'o.organization_id')->on('ag.offering_id', 'o.id'))
            ->join('users as u', 'a.user_id', '=', 'u.id')->where('a.organization_id', $org->id)->whereIn('a.state', ['pending_marking', 'graded']);
        if ($scope !== null) {
            $list->whereExists(fn ($q) => $q->selectRaw('1')->from('learning_grants as g')->join('learning_facilitators as f', fn ($join) => $join->on('g.organization_id', 'f.organization_id')->on('g.offering_id', 'f.offering_id'))->whereColumn('g.organization_id', 'a.organization_id')->whereColumn('g.id', 'a.grant_id')->where('f.membership_id', $scope->id)->where('f.active', true));
        }
        // Options and all filters share the same tenant and facilitator scope.
        $options = ['offerings' => (clone $list)->select('o.id', 'o.title')->distinct()->orderBy('o.title')->orderBy('o.id')->limit(100)->get()->all(), 'locales' => (clone $list)->select('a.locale')->distinct()->orderBy('a.locale')->limit(100)->pluck('a.locale')->all()];
        if ($filters['search'] !== '') {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $list->where(fn ($q) => $q->whereRaw('LOWER(u.name) LIKE ?', [$term])->orWhereRaw('LOWER(d.title) LIKE ?', [$term]));
        }
        if ($filters['status'] === 'pending') {
            $list->where('a.state', 'pending_marking');
        } elseif ($filters['status'] === 'unreleased') {
            $list->where('a.state', 'graded')->whereNull('a.released_at');
        } elseif ($filters['status'] === 'released') {
            $list->whereNotNull('a.released_at');
        }
        if ($filters['locale'] !== '') {
            $list->where('a.locale', $filters['locale']);
        }
        if ($filters['kind'] !== '') {
            $list->where('d.kind', $filters['kind']);
        }
        if ($filters['offering'] !== null) {
            $list->where('o.id', $filters['offering']);
        }
        $list = $list->orderByRaw("CASE WHEN a.state='pending_marking' THEN 0 WHEN a.released_at IS NULL THEN 1 ELSE 2 END")->orderByDesc('a.id')->paginate(20, ['a.id', 'a.state', 'a.locale', 'a.released_at', 'a.submitted_at', 'd.title', 'u.name', 'o.title as offering'], 'page', $page);
        $selected = null;
        if ($attemptId !== null) {
            if ($scope !== null) {
                abort_unless(app(FacilitatorAuthority::class)->canMark($org, $scope, $attemptId), 404);
            }
            $attempt = LearningAttempt::query()->where('organization_id', $org->id)->whereIn('state', ['pending_marking', 'graded'])->whereKey($attemptId)->firstOrFail();
            $version = LearningAssessmentVersion::query()->where('organization_id', $org->id)->whereKey($attempt->version_id)->firstOrFail();
            $definition = $version->definition;
            $locale = $attempt->locale;
            $questions = [];
            $files = collect($this->evidence->files($attempt))->keyBy('key');
            foreach ($definition['sections'] as $section) {
                foreach ($section['questions'] as $q) {
                    $answer = $attempt->answers[$q['id']] ?? null;
                    if (is_array($answer)) {
                        $labels = [];
                        foreach ($q['choices'] as $c) {
                            if (in_array($c['id'], $answer, true)) {
                                $labels[] = $c['labels'][$locale];
                            }
                        }
                        $answer = implode(', ', $labels);
                    }
                    $questions[] = ['id' => $q['id'], 'type' => $q['type'], 'prompt' => $q['prompts'][$locale], 'answer' => $q['type'] === 'file' ? null : $answer, 'evidence' => $q['type'] === 'file' && is_string($answer) ? $files->get($answer) : null, 'rubric' => array_map(fn ($r) => ['id' => $r['id'], 'label' => $r['labels'][$locale], 'weight' => $r['weight']], $q['rubric'])];
                }
            }
            $corrections = LearningGradeCorrection::query()->where('organization_id', $org->id)->where('attempt_id', $attempt->id)->orderByDesc('revision')->limit(100)->get();
            $latest = $corrections->first();
            $selected = ['id' => $attempt->id, 'title' => $definition['titles'][$locale], 'state' => $attempt->state, 'locale' => $locale, 'name' => DB::table('users')->where('id', $attempt->user_id)->value('name'), 'submittedAt' => $attempt->submitted_at?->toIso8601String(), 'questions' => $questions, 'marks' => $latest === null ? $attempt->marks : $latest->marks, 'feedback' => $latest === null ? $attempt->feedback : $latest->feedback, 'score' => $latest === null ? $attempt->score : $latest->score, 'passed' => $latest === null ? $attempt->passed : $latest->passed, 'gradeRevision' => $latest === null ? 0 : $latest->revision, 'originalScore' => $scope === null ? $attempt->score : null, 'corrections' => $scope !== null ? [] : $corrections->map(fn (LearningGradeCorrection $row) => ['revision' => $row->revision, 'score' => $row->score, 'reason' => $row->reason, 'createdAt' => $row->created_at->toIso8601String()])->all(), 'released' => $attempt->released_at !== null];
        }

        return ['queue' => ['rows' => $list->items(), 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()], 'selected' => $selected, 'filters' => $filters, 'filterOptions' => $options];
    }
}
