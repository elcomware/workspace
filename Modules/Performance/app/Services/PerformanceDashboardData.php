<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\People\StaffDirectory;
use App\Contracts\People\StaffMember;
use App\Contracts\Strategy\AnnualTarget;
use App\Contracts\Strategy\AnnualTargets;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\Evaluation;
use Modules\Performance\Models\GoalEvidence;
use Modules\Performance\Models\ReviewDecision;
use Modules\Performance\Support\ReviewFlow;

/**
 * Props for the annual reviews screen. People staff see every review; other
 * colleagues see the reviews they take part in, limited to their role:
 * peers see shared evidence and their own feedback, the employee sees the
 * other ratings only once the result is released.
 */
final class PerformanceDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly StaffDirectory $staff,
        private readonly AnnualTargets $targets,
        private readonly MemberDirectory $members,
        private readonly ReviewScores $scores,
    ) {}

    public function canManage(Membership $membership): bool
    {
        $permissions = $this->access->effectivePermissionCodes($membership);

        return in_array('performance.manage', $permissions, true) || in_array('access.manage', $permissions, true);
    }

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $canManage = $this->canManage($membership);
        $staff = $this->staff->forOrganization($organization->id);
        $staffById = [];
        foreach ($staff as $member) {
            $staffById[$member->employeeId] = $member;
        }
        $me = $this->staff->forMembership($organization->id, $membership->id)?->employeeId;
        $names = $this->members->displayNames($organization->id);
        foreach ($staff as $member) {
            if ($member->membershipId !== null) {
                $names[$member->membershipId] = $member->name;
            }
        }

        $targets = $this->targets->forOrganization($organization->id);
        foreach ($targets as $target) {
            $this->targetMap[$target->indicatorId] = $target;
        }

        $appraisals = Appraisal::query()
            ->where('organization_id', $organization->id)
            ->with(['cycle', 'goals.evidence', 'evaluations.scores', 'decisions'])
            ->orderByDesc('id')
            ->get();

        $reviews = [];
        foreach ($appraisals as $appraisal) {
            $role = ReviewFlow::roleOf($appraisal, $me);
            if (! $canManage && $role === '') {
                continue;
            }
            $reviews[] = $this->review($appraisal, $role, $canManage, $staffById, $names, $membership->id);
        }

        return [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
            'canManage' => $canManage,
            'me' => $me,
            'today' => now()->toDateString(),
            'steps' => ReviewFlow::STEPS,
            'defaultLabels' => ReviewFlow::DEFAULT_LABELS,
            'staff' => array_map(static fn (StaffMember $s): array => [
                'id' => $s->employeeId,
                'name' => $s->name,
                'unit' => $s->unit ?? '—',
                'manager_id' => $s->managerId,
            ], $staff),
            'targets' => array_map(static fn (AnnualTarget $t): array => [
                'id' => $t->indicatorId,
                'year' => $t->year,
                'unit' => $t->unit,
                'objective' => $t->objective,
                'plan' => $t->plan,
                'measure' => $t->measure,
                'target' => $t->target,
                'symbol' => $t->symbol,
                'actual' => $t->actual,
            ], $canManage ? $targets : []),
            'reviews' => $reviews,
        ];
    }

    /**
     * @param  array<int, StaffMember>  $staff
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function review(Appraisal $appraisal, string $role, bool $canManage, array $staff, array $names, int $membershipId): array
    {
        $closed = ReviewFlow::isClosed($appraisal);
        $supervisor = $canManage || $role === 'Manager';
        $includeResults = $supervisor || ($closed && $role === 'Self');
        $person = static fn (?int $employeeId): string => $employeeId !== null && isset($staff[$employeeId]) ? $staff[$employeeId]->name : 'Team member';
        $by = static fn (?int $membership): string => $membership !== null ? ($names[$membership] ?? 'Team member') : 'Team member';
        $date = static fn (?\DateTimeInterface $at): ?string => $at?->format(\DateTimeInterface::ATOM);

        $evaluations = $appraisal->evaluations->keyBy('perspective');
        $weights = array_map(
            static fn (string $step, int $i): int => (int) round((float) ($evaluations->get(strtolower($step))->weight ?? ReviewFlow::DEFAULT_WEIGHTS[$i])),
            ReviewFlow::REVIEWERS,
            array_keys(ReviewFlow::REVIEWERS),
        );

        $ratings = [];
        foreach (ReviewFlow::REVIEWERS as $step) {
            /** @var Evaluation|null $evaluation */
            $evaluation = $evaluations->get(strtolower($step));
            if ($evaluation === null || $evaluation->submitted_at === null || (! $includeResults && $role !== $step)) {
                continue;
            }
            $ratings[] = [
                'id' => $step,
                'by' => $by($evaluation->recorded_by),
                'at' => $date($evaluation->submitted_at),
                'score' => round($this->scores->reviewer($appraisal, $evaluation), 4),
                'answers' => $evaluation->scores->map(static fn ($s): array => [
                    'id' => $s->goal_id,
                    'score' => (int) round((float) $s->score),
                    'note' => $s->feedback,
                ])->values()->all(),
            ];
        }

        $evidence = [];
        foreach ($appraisal->goals as $goal) {
            foreach ($goal->evidence as $item) {
                /** @var GoalEvidence $item */
                if ($role === 'Peer' && ! $canManage && ! $item->shared && $item->submitted_by !== $membershipId) {
                    continue;
                }
                $evidence[] = [
                    'id' => $item->id,
                    'objective' => $goal->id,
                    'by' => $by($item->submitted_by),
                    'at' => $date($item->created_at),
                    'note' => $item->comment ?? '',
                    'ref' => $item->reference ?? '',
                    'shared' => $item->shared,
                    'file' => $item->attachment_name,
                ];
            }
        }

        $decisions = $appraisal->decisions->sortBy('decided_at')->values();
        if (! $canManage) {
            $decisions = $includeResults && $closed ? $decisions->slice(-1)->values() : collect();
        }

        return [
            'id' => $appraisal->id,
            'name' => $appraisal->cycle->name,
            'employee' => $appraisal->employee_id,
            'employeeName' => $person($appraisal->employee_id),
            'unit' => isset($staff[$appraisal->employee_id]) ? ($staff[$appraisal->employee_id]->unit ?? '—') : '—',
            'manager' => $appraisal->manager_id,
            'managerName' => $person($appraisal->manager_id),
            'peer' => $appraisal->peer_id,
            'peerName' => $person($appraisal->peer_id),
            'year' => $appraisal->cycle->year ?? (int) $appraisal->cycle->starts->format('Y'),
            'deadline' => ($appraisal->deadline ?? $appraisal->cycle->ends)->toDateString(),
            'weights' => $weights,
            'labels' => ReviewFlow::labels($appraisal),
            'phase' => in_array($appraisal->phase, ReviewFlow::STEPS, true) ? $appraisal->phase : 'Self',
            'role' => $role,
            'acknowledged' => $date($appraisal->acknowledged_at) ?? '',
            'leaveDefault' => isset($staff[$appraisal->employee_id]) ? $staff[$appraisal->employee_id]->annualLeaveDays : null,
            'evidenceCount' => count($evidence),
            'goals' => $appraisal->goals->map(fn ($g): array => [
                'id' => $g->id,
                'goalId' => $g->indicator_id,
                'title' => $g->title,
                'result' => $g->result ?? '',
                'weight' => (int) round((float) $g->weight),
                'indicator' => $g->indicator_id !== null ? $this->indicator($g->indicator_id) : null,
            ])->values()->all(),
            'evidence' => $evidence,
            'ratings' => $ratings,
            'weighted' => $includeResults ? $this->scores->weighted($appraisal) : null,
            'decisions' => $decisions->map(static fn (ReviewDecision $d): array => [
                'id' => $d->id,
                'by' => $by($d->decided_by),
                'at' => $date($d->decided_at),
                'reason' => $d->reason,
                'reference' => $d->reference ?? '',
                'level' => $d->level ?? 3,
                'bonus' => (float) ($d->bonus ?? 0),
                'leave' => (float) ($d->leave_days ?? 0),
                'next' => $d->development_plan ?? '',
                'message' => $d->message ?? '',
            ])->values()->all(),
        ];
    }

    /** @var array<int, AnnualTarget> */
    private array $targetMap = [];

    /** @return array{measure: string, target: float, symbol: string, actual: float|null, year: int}|null */
    private function indicator(int $indicatorId): ?array
    {
        $t = $this->targetMap[$indicatorId] ?? null;

        return $t === null ? null : ['measure' => $t->measure, 'target' => $t->target, 'symbol' => $t->symbol, 'actual' => $t->actual, 'year' => $t->year];
    }
}
