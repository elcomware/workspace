<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\People\StaffDirectory;
use App\Contracts\Strategy\AnnualTargets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\EmployeeGoal;
use Modules\Performance\Models\Evaluation;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Support\ReviewFlow;

/**
 * Opens one colleague's annual review: objectives, three weighted reviewers
 * and five rating labels, locked once the cycle starts.
 */
final class OpenAnnualReview
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly StaffDirectory $staff,
        private readonly AnnualTargets $targets,
    ) {}

    /**
     * @param  array{
     *     employee_id: int, manager_id: int, peer_id: int, name: string, year: int, deadline: string,
     *     weights: list<int>, labels: list<string>,
     *     objectives: list<array{indicator_id: int|null, title: string, result: string, weight: int}>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Appraisal
    {
        $ids = [$data['employee_id'], $data['manager_id'], $data['peer_id']];
        if (count(array_unique($ids)) !== 3) {
            throw ValidationException::withMessages(['peer_id' => __('Enter a cycle name, three different participants and five distinct labels.')]);
        }
        foreach ($ids as $id) {
            if ($this->staff->find($organization->id, $id) === null) {
                throw ValidationException::withMessages(['employee_id' => __('Choose colleagues from this organisation.')]);
            }
        }
        $labels = array_map('trim', $data['labels']);
        if (count($labels) !== 5 || in_array('', $labels, true) || count(array_unique($labels)) !== 5) {
            throw ValidationException::withMessages(['labels' => __('Enter a cycle name, three different participants and five distinct labels.')]);
        }
        if (array_sum($data['weights']) !== 100 || array_sum(array_column($data['objectives'], 'weight')) !== 100) {
            throw ValidationException::withMessages(['weights' => __('Reviewer weights and objective weights must each total 100%.')]);
        }
        foreach ($data['objectives'] as $objective) {
            if ($objective['indicator_id'] !== null && $this->targets->find($organization->id, $objective['indicator_id']) === null) {
                throw ValidationException::withMessages(['objectives' => __('Link objectives to this organisation’s annual plan.')]);
            }
        }
        $exists = Appraisal::query()
            ->where('appraisals.organization_id', $organization->id)
            ->where('employee_id', $data['employee_id'])
            ->whereHas('cycle', fn ($q) => $q->where('year', $data['year']))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['employee_id' => __('There is already an annual cycle for this colleague and year.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $labels): Appraisal {
            $cycle = ReviewCycle::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'name' => trim($data['name']), 'year' => $data['year'], 'workflow' => 'legacy'],
                ['starts' => $data['year'].'-01-01', 'ends' => max($data['deadline'], $data['year'].'-01-01'), 'status' => 'open', 'annual_plan_id' => null],
            );
            if ($cycle->ends->toDateString() < $data['deadline']) {
                $cycle->forceFill(['ends' => $data['deadline']])->save();
            }

            $appraisal = Appraisal::create([
                'organization_id' => $organization->id,
                'cycle_id' => $cycle->id,
                'employee_id' => $data['employee_id'],
                'manager_id' => $data['manager_id'],
                'peer_id' => $data['peer_id'],
                'status' => 'open',
                'phase' => 'Self',
                'deadline' => $data['deadline'],
                'labels' => $labels,
                'opened_by' => $actor->id,
            ]);

            foreach ($data['objectives'] as $position => $objective) {
                $target = $objective['indicator_id'] === null ? null : $this->targets->find($organization->id, $objective['indicator_id']);
                EmployeeGoal::create([
                    'organization_id' => $organization->id,
                    'appraisal_id' => $appraisal->id,
                    'indicator_id' => $objective['indicator_id'],
                    'title' => trim($objective['title']),
                    'result' => trim($objective['result']),
                    'target' => $target?->target,
                    'weight' => $objective['weight'],
                    'position' => $position,
                ]);
            }

            $reviewers = ['self' => $data['employee_id'], 'peer' => $data['peer_id'], 'manager' => $data['manager_id']];
            foreach (array_keys($reviewers) as $i => $perspective) {
                Evaluation::create([
                    'organization_id' => $organization->id,
                    'appraisal_id' => $appraisal->id,
                    'reviewer_id' => $reviewers[$perspective],
                    'perspective' => $perspective,
                    'weight' => $data['weights'][$i] ?? ReviewFlow::DEFAULT_WEIGHTS[$i],
                ]);
            }

            $this->audit->record($organization, $actor, 'performance.review.opened', 'appraisal', $appraisal->id, [
                'employee_id' => $appraisal->employee_id,
                'year' => $data['year'],
            ]);

            return $appraisal;
        });
    }
}
