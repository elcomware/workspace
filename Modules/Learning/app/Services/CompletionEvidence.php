<?php

namespace Modules\Learning\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningCompletionPolicy;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;

final readonly class CompletionEvidence
{
    public function __construct(private CurriculumAuthority $authority) {}

    public function freeze(LearningOffering $offering): void
    {
        $policy = LearningCompletionPolicy::query()->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->first();
        if ($policy === null || $policy->frozen_at !== null) {
            return;
        }
        $release = CurriculumRelease::query()->where('organization_id', $offering->organization_id)->whereKey($offering->release_id)->firstOrFail();
        $included = [$offering->course_node_id => true];
        $lessons = [];
        foreach ($release->snapshot as $node) {
            if ($node['parent_id'] !== null && isset($included[$node['parent_id']])) {
                $included[$node['id']] = true;
                if ($node['kind'] === 'lesson' && LessonAccessPolicy::required($node)) {
                    $lessons[] = $node['id'];
                }
            }
        }
        if ($lessons === []) {
            $this->authority->invalid('completion', 'Choose an offering with reviewed lessons.');
        }
        $assessments = [];
        $versions = LearningAssessmentVersion::query()->join('learning_assessments as a', fn ($join) => $join->on('learning_assessment_versions.organization_id', 'a.organization_id')->on('learning_assessment_versions.assessment_id', 'a.id'))
            ->where('learning_assessment_versions.organization_id', $offering->organization_id)->where('learning_assessment_versions.release_id', $offering->release_id)->whereIn('learning_assessment_versions.lesson_node_id', $lessons)->where('a.kind', 'summative')
            ->orderBy('learning_assessment_versions.id')->limit(101)->get(['learning_assessment_versions.*']);
        foreach ($versions as $version) {
            if ($version->definition['kind'] === 'summative') {
                $assessments[] = ['version' => $version->id, 'threshold' => $version->definition['pass_threshold'], 'title' => $version->definition['titles'][$offering->locale]];
            }
        }
        if ($policy->rule === 'summative' && ($assessments === [] || count($assessments) > 100)) {
            $this->authority->invalid('completion', 'Publish between one and 100 summative assessments for this rule.');
        }
        if ($policy->rule === 'lessons' && $assessments !== []) {
            $this->authority->invalid('completion', 'This offering contains summative assessments. Require their passing results or disable completion records.');
        }
        $policy->update(['requirements' => ['lesson_ids' => $lessons, 'assessments' => $assessments, 'attempt_selection' => 'highest_released_effective_score'], 'frozen_at' => now()]);
    }

    /**
     * @param  list<int>|null  $knownCompleted
     * @return array<string,mixed>
     */
    public function evaluate(LearningGrant $grant, ?array $knownCompleted = null): array
    {
        $policy = LearningCompletionPolicy::query()->where('organization_id', $grant->organization_id)->where('offering_id', $grant->offering_id)->where('release_id', $grant->release_id)->whereNotNull('frozen_at')->first();
        if ($policy === null || $policy->requirements === null) {
            return ['eligible' => false, 'policyId' => null, 'rule' => 'none', 'lessons' => ['completed' => 0, 'required' => 0], 'assessments' => []];
        }
        $requirements = $policy->requirements;
        $completed = $knownCompleted === null ? DB::table('learning_progress')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->whereIn('node_id', $requirements['lesson_ids'])->pluck('node_id')->map(fn ($id) => (int) $id)->all() : array_values(array_intersect($requirements['lesson_ids'], $knownCompleted));
        $versions = array_column($requirements['assessments'], 'version');
        $rows = $versions === [] ? collect() : $this->results($grant, $versions);
        $assessments = [];
        $eligible = $grant->state === 'active' && count($completed) === count($requirements['lesson_ids']);
        foreach ($requirements['assessments'] as $required) {
            $attempts = $rows->where('version_id', $required['version']);
            $best = $attempts->filter(fn ($row) => $row->released_at !== null && $row->effective_score !== null)->sortBy([['effective_score', 'desc'], ['id', 'asc']])->first();
            $passed = $best !== null && (int) $best->effective_score >= $required['threshold'];
            $pending = $attempts->contains(fn ($row) => in_array($row->state, ['pending_marking', 'started'], true) || ($row->state === 'graded' && $row->released_at === null));
            $assessments[] = ['version' => $required['version'], 'title' => $required['title'], 'threshold' => $required['threshold'], 'attempt_id' => $best === null ? null : (int) $best->id, 'grade_revision' => $best === null ? null : (int) $best->grade_revision, 'score' => $best === null ? null : (int) $best->effective_score, 'state' => $passed ? 'passed' : ($best === null ? ($pending ? 'pending' : 'missing') : 'not_passed'), 'pending' => $pending];
            $eligible = $eligible && $passed;
        }

        return ['eligible' => $eligible, 'policyId' => $policy->id, 'rule' => $policy->rule, 'lessons' => ['completed' => count($completed), 'required' => count($requirements['lesson_ids'])], 'completedLessonIds' => $completed, 'assessments' => $assessments, 'attemptSelection' => $requirements['attempt_selection']];
    }

    /**
     * @param  list<int>  $versions
     * @return Collection<int, \stdClass>
     */
    private function results(LearningGrant $grant, array $versions): Collection
    {
        $scope = DB::table('learning_attempts')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->where('release_id', $grant->release_id)->whereIn('version_id', $versions);
        $latest = DB::table('learning_grade_corrections')->where('organization_id', $grant->organization_id)->whereIn('attempt_id', (clone $scope)->select('id'))->selectRaw('attempt_id, MAX(revision) AS revision')->groupBy('attempt_id');

        return DB::table('learning_attempts as a')->where('a.organization_id', $grant->organization_id)->where('a.grant_id', $grant->id)->where('a.release_id', $grant->release_id)->whereIn('a.version_id', $versions)
            ->leftJoinSub($latest, 'r', 'a.id', '=', 'r.attempt_id')->leftJoin('learning_grade_corrections as c', fn ($j) => $j->on('a.organization_id', 'c.organization_id')->on('a.id', 'c.attempt_id')->on('r.revision', 'c.revision'))
            ->select(['a.id', 'a.version_id', 'a.state', 'a.released_at'])->selectRaw('COALESCE(c.score, a.score) AS effective_score, COALESCE(c.revision, 0) AS grade_revision')->get();
    }

    public function reviewNeeded(LearningCompletionRecord $record): bool
    {
        return $this->snapshotReviewNeeded($record->organization_id, $record->evidence);
    }

    /** @param array<string,mixed> $evidence */
    public function snapshotReviewNeeded(int $organizationId, array $evidence): bool
    {
        return $this->changed($evidence, $this->revisions($organizationId, [$evidence]));
    }

    /**
     * @param  list<array<string,mixed>>  $snapshots
     * @return array<int,int>
     */
    public function revisions(int $organizationId, array $snapshots): array
    {
        $ids = [];
        foreach ($snapshots as $snapshot) {
            foreach ($snapshot['assessments'] ?? [] as $row) {
                if ($row['attempt_id'] !== null) {
                    $ids[] = $row['attempt_id'];
                }
            }
        }
        if ($ids === []) {
            return [];
        }

        return DB::table('learning_grade_corrections')->where('organization_id', $organizationId)->whereIn('attempt_id', array_unique($ids))->selectRaw('attempt_id, MAX(revision) AS revision')->groupBy('attempt_id')->pluck('revision', 'attempt_id')->map(fn ($revision) => (int) $revision)->all();
    }

    /**
     * @param  array<string,mixed>  $evidence
     * @param  array<int,int>  $revisions
     */
    public function changed(array $evidence, array $revisions): bool
    {
        foreach ($evidence['assessments'] ?? [] as $row) {
            if ((int) ($revisions[$row['attempt_id']] ?? 0) !== $row['grade_revision']) {
                return true;
            }
        }

        return false;
    }
}
