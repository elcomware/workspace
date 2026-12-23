<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewCycle;

/**
 * Manager-only, count-only matrix for one exact launched questionnaire cohort.
 * Existing employee/group lead result audiences are not widened by this read.
 */
final class TalentMatrix
{
    public function __construct(private readonly AccessControl $access, private readonly TalentMatrixCounts $counts) {}

    /** @return array<string,mixed> */
    public function cohort(Organization $org, Membership $actor, int $cycleId, int $launchId): array
    {
        return DB::transaction(function () use ($org, $actor, $cycleId, $launchId): array {
            $this->access->lockGlobalPermission($org, $actor, 'performance.manage');
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->whereKey($cycleId)->firstOrFail();
            $launch = DB::table('review_questionnaire_launches as l')
                ->join('review_roster_proposals as r', fn (JoinClause $j) => $j->on('r.organization_id', 'l.organization_id')->on('r.id', 'l.roster_id'))
                ->where('l.organization_id', $org->id)->where('l.cycle_id', $cycleId)->where('l.id', $launchId)
                ->first(['l.launched_at', 'r.scope', 'r.subject_id', 'r.as_of', 'r.include_descendants']);
            abort_if($launch === null, 404);
            // No historical group mapping can safely be inferred for individual
            // launches. A one-person result remains on the existing result page.
            abort_if($launch->scope === 'individual', 404);
            $targets = DB::table('review_questionnaire_targets')
                ->where('organization_id', $org->id)->where('cycle_id', $cycleId)->where('launch_id', $launchId)
                ->where('subject_kind', 'employee')->whereNotNull('employee_id')->orderBy('id')->limit(501)
                ->select(['id', 'organization_id', 'cycle_id', 'employee_id']);
            $postgres = DB::getDriverName() === 'pgsql';
            $projection = $postgres
                ? "p.result->'nineBox' as placement, p.result->>'method' as method, p.result->>'policyVersion' as result_policy_version, jsonb_typeof(p.result->'policyVersion') as result_policy_type, policy.definition->'axisThresholds' as thresholds"
                : "case when json_valid(p.result) then json_extract(p.result, '$.nineBox') end as placement, case when json_valid(p.result) then json_extract(p.result, '$.method') end as method, case when json_valid(p.result) then json_extract(p.result, '$.policyVersion') end as result_policy_version, case when json_valid(p.result) then json_type(p.result, '$.policyVersion') end as result_policy_type, case when json_valid(policy.definition) then json_extract(policy.definition, '$.axisThresholds') end as thresholds";
            // One snapshot, bounded targets first, then indexed latest publication per exact target.
            $rows = DB::query()->fromSub($targets, 't')
                ->leftJoin('questionnaire_result_publications as p', fn (JoinClause $j) => $j->on('p.organization_id', 't.organization_id')->on('p.target_id', 't.id')
                    ->whereRaw('p.id = (select q.id from questionnaire_result_publications q where q.organization_id = t.organization_id and q.target_id = t.id order by q.version desc limit 1)'))
                ->leftJoin('questionnaire_moderation_snapshots as m', fn (JoinClause $j) => $j->on('m.organization_id', 'p.organization_id')->on('m.target_id', 'p.target_id')->on('m.id', 'p.moderation_snapshot_id')->on('m.cycle_id', 't.cycle_id'))
                ->leftJoin('questionnaire_scoring_policies as policy', fn (JoinClause $j) => $j->on('policy.organization_id', 'm.organization_id')->on('policy.cycle_id', 'm.cycle_id')->on('policy.template_version_id', 'm.template_version_id')->on('policy.id', 'm.policy_id'))
                ->orderBy('t.id')->select(['t.employee_id', 'p.id as publication_id', 'policy.id as policy_id', 'policy.version as policy_version'])
                ->selectRaw($projection)->get();
            if ($rows->count() > 500) {
                throw ValidationException::withMessages(['cohort' => __('Choose a smaller confirmed review cohort.')]);
            }
            $data = [];
            $metadata = [];
            foreach ($rows as $row) {
                $decoded = is_string($row->placement) ? json_decode($row->placement, true) : null;
                $policyId = $row->policy_id === null ? null : (int) $row->policy_id;
                $thresholds = is_string($row->thresholds) ? json_decode($row->thresholds, true) : null;
                $performance = $this->thresholdPair(is_array($thresholds) ? ($thresholds['performance'] ?? null) : null);
                $development = $this->thresholdPair(is_array($thresholds) ? ($thresholds['development'] ?? null) : null);
                if ($policyId !== null) {
                    $metadata[$policyId] = ['policyVersion' => (int) $row->policy_version, 'thresholds' => ['performance' => $performance, 'development' => $development]];
                }
                $valid = $policyId !== null && $performance !== null && $development !== null
                    && $row->method === 'questionnaire-publication-v1' && $row->result_policy_type === ($postgres ? 'number' : 'integer') && (string) $row->result_policy_version === (string) $row->policy_version;
                $data[] = ['employee' => (int) $row->employee_id, 'published' => $row->publication_id !== null,
                    'policy' => $policyId, 'placement' => $valid && is_array($decoded) ? $decoded : null];
            }
            $result = $this->counts->count($data);
            foreach ($result['policies'] as &$group) {
                $group += $metadata[$group['policy']];
            }
            unset($group);
            $this->access->lockGlobalPermission($org, $actor, 'performance.manage');

            return ['cycle' => ['id' => $cycle->id, 'name' => $cycle->name],
                'cohort' => ['id' => $launchId, 'scope' => $launch->scope, 'confirmedAsOf' => substr((string) $launch->as_of, 0, 10), 'launchedAt' => $launch->launched_at, 'includeDescendants' => (bool) $launch->include_descendants],
                'observedAt' => now()->toIso8601String(), 'counts' => $result];
        }, 3);
    }

    /** @return array{middle:string,high:string}|null */
    private function thresholdPair(mixed $value): ?array
    {
        if (! is_array($value) || ! is_string($value['middle'] ?? null) || ! is_string($value['high'] ?? null)) {
            return null;
        }
        foreach ([$value['middle'], $value['high']] as $threshold) {
            if (preg_match('/\A(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,6})?\z/', $threshold) !== 1) {
                return null;
            }
        }
        $middle = BigDecimal::of($value['middle']);
        $high = BigDecimal::of($value['high']);
        if ($middle->isLessThanOrEqualTo(0) || $middle->isGreaterThanOrEqualTo($high) || $high->isGreaterThan(100)) {
            return null;
        }

        return ['middle' => $value['middle'], 'high' => $value['high']];
    }
}
