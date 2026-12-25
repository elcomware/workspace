<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;

final class LearningTranscript
{
    /** @return array<string,mixed>|null */
    public function own(User $user, int $grantId, int $page): ?array
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }
        $grant = LearningGrant::query()->where('user_id', $user->id)->whereKey($grantId)->first();

        return $grant === null ? null : $this->report($grant, $page);
    }

    /** @return array<string,mixed> Released attempts and the latest corrected score, not an invented overall grade. */
    public function summary(LearningGrant $grant): array
    {
        $scope = DB::table('learning_attempts')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->where('user_id', $grant->user_id)->where('release_id', $grant->release_id)->where('state', 'graded')->whereNotNull('released_at');
        $revisions = DB::table('learning_grade_corrections')->where('organization_id', $grant->organization_id)->whereIn('attempt_id', (clone $scope)->select('id'))->selectRaw('attempt_id, MAX(revision) AS revision')->groupBy('attempt_id');
        $released = DB::table('learning_attempts as a')->leftJoinSub($revisions, 'r', 'a.id', '=', 'r.attempt_id')->leftJoin('learning_grade_corrections as c', fn ($j) => $j->on('a.organization_id', 'c.organization_id')->on('a.id', 'c.attempt_id')->on('r.revision', 'c.revision'))->whereIn('a.id', $scope->select('id'));
        $stats = (clone $released)->selectRaw('COUNT(*) AS released, SUM(CASE WHEN (CASE WHEN c.id IS NULL THEN a.passed ELSE c.passed END) = true THEN 1 ELSE 0 END) AS passed')->first();
        $latest = $released->orderByDesc('a.released_at')->orderByDesc('a.id')->selectRaw('COALESCE(c.score, a.score) AS score, a.released_at')->first();

        return ['released' => (int) ($stats->released ?? 0), 'passed' => (int) ($stats->passed ?? 0), 'latestScore' => $latest === null ? null : (int) $latest->score, 'releasedAt' => $latest?->released_at];
    }

    /** @return array<string,mixed> */
    public function report(LearningGrant $grant, int $page): array
    {
        $offering = LearningOffering::query()->where('organization_id', $grant->organization_id)->where('release_id', $grant->release_id)->whereKey($grant->offering_id)->firstOrFail();
        $organization = Organization::query()->whereKey($grant->organization_id)->firstOrFail();
        $issuer = $organization->name;
        $brand = $organization->slug === config('learning.brand_organization') ? ['name' => config('learning.brand_name'), 'tagline' => config(str_starts_with(app()->getLocale(), 'fr') ? 'learning.brand_tagline_fr' : 'learning.brand_tagline_en')] : null;
        $learner = User::query()->whereKey($grant->user_id)->value('name');
        $scope = DB::table('learning_attempts')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->where('user_id', $grant->user_id)->where('release_id', $grant->release_id);
        $revisions = DB::table('learning_grade_corrections')->where('organization_id', $grant->organization_id)->whereIn('attempt_id', (clone $scope)->select('id'))->selectRaw('attempt_id, MAX(revision) AS revision')->groupBy('attempt_id');
        $list = DB::table('learning_attempts as a')
            ->join('learning_assessment_versions as v', fn ($j) => $j->on('a.organization_id', 'v.organization_id')->on('a.version_id', 'v.id')->on('a.release_id', 'v.release_id'))
            ->leftJoinSub($revisions, 'r', 'a.id', '=', 'r.attempt_id')
            ->leftJoin('learning_grade_corrections as c', fn ($j) => $j->on('a.organization_id', 'c.organization_id')->on('a.id', 'c.attempt_id')->on('r.revision', 'c.revision'))
            ->whereIn('a.id', $scope->select('id'))
            ->select(['a.id', 'a.attempt_no', 'a.locale', 'a.state', 'a.deadline_at', 'a.released_at', 'a.submitted_at', 'v.definition', 'v.revision as version_revision'])
            ->selectRaw('COALESCE(c.score, a.score) AS score, CASE WHEN c.id IS NULL THEN a.passed ELSE c.passed END AS passed, COALESCE(c.revision, 0) AS grade_revision')
            ->orderBy('a.id')->paginate(30, ['*'], 'page', $page);
        $rows = [];
        foreach ($list->items() as $row) {
            $definition = json_decode($row->definition, true, 512, JSON_THROW_ON_ERROR);
            $released = $row->state === 'graded' && $row->released_at !== null;
            $state = $released
                ? ($row->passed === null ? 'recorded' : ($row->passed ? 'passed' : 'not_passed'))
                : ($row->state === 'expired' || ($row->state === 'started' && $row->deadline_at !== null && now()->greaterThanOrEqualTo($row->deadline_at)) ? 'expired' : 'pending');
            $rows[] = [
                'id' => (int) $row->id,
                'title' => $definition['titles'][$row->locale],
                'kind' => $definition['kind'],
                'locale' => $row->locale,
                'attempt' => (int) $row->attempt_no,
                'version' => (int) $row->version_revision,
                'status' => $state,
                'score' => $released && $row->score !== null ? (int) $row->score : null,
                'revision' => $released ? (int) $row->grade_revision : null,
                'releasedAt' => $released ? $row->released_at : null,
            ];
        }

        return ['grantId' => $grant->id, 'course' => $offering->title, 'issuer' => $issuer, 'brand' => $brand, 'learner' => $learner, 'generatedAt' => now()->toIso8601String(), 'rows' => $rows, 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()];
    }
}
