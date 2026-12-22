<?php

namespace Modules\Performance\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\EmployeeGoal;
use Modules\Performance\Models\Evaluation;
use Modules\Performance\Models\GoalEvidence;
use Modules\Performance\Models\GoalScore;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Models\ReviewDecision;
use Modules\Performance\Support\ReviewFlow;

/**
 * Idempotent demo annual reviews for the elcomware-studio workspace: one
 * review per stage of the flow (self feedback, manager feedback, released).
 */
class PerformanceDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        if ($organization === null) {
            return;
        }
        $staff = DB::table('employees')->where('organization_id', $organization->id)->whereNull('left_on')->orderBy('staff_no')->get(['id', 'member_id'])->all();
        if (count($staff) < 3) {
            return;
        }
        [$director, $second, $third] = array_map(static fn (object $e): array => ['id' => (int) $e->id, 'member' => $e->member_id === null ? null : (int) $e->member_id], array_slice($staff, 0, 3));
        $recorder = $director['member'] ?? DB::table('memberships')->where('organization_id', $organization->id)->value('id');
        if ($recorder === null) {
            return;
        }
        $indicator = DB::table('indicators')->where('organization_id', $organization->id)->value('id');

        // Older appraisals created before annual reviews existed: give them reviewers, labels and an objective.
        foreach (Appraisal::query()->where('organization_id', $organization->id)->whereNull('labels')->with('cycle')->get() as $old) {
            $peer = collect([$director, $second, $third])->first(fn (array $s): bool => ! in_array($s['id'], [$old->employee_id, $old->manager_id], true));
            $old->forceFill(['peer_id' => $peer['id'] ?? null, 'labels' => ReviewFlow::DEFAULT_LABELS, 'deadline' => $old->cycle->ends, 'phase' => 'Self'])->save();
            if ($old->cycle->year === null) {
                $old->cycle->forceFill(['year' => (int) $old->cycle->starts->format('Y')])->save();
            }
            $this->goal($old, 0, null, 'Deliver the agreed mid-year milestones', 'Milestones signed off by the client and the project lead.', 100);
            $this->evaluations($old, [$old->employee_id, $peer['id'] ?? $old->manager_id, $old->manager_id]);
        }

        // Manager feedback due: self and peer assessments are in.
        $review = $this->review($organization->id, 'Annual performance review', 2026, $third['id'], $director['id'], $second['id'], 'Manager', '2026-12-31', $recorder);
        $goals = [
            $this->goal($review, 0, $indicator === null ? null : (int) $indicator, 'Ship sprints on the agreed baseline', 'Sprint reports show at least 95% of committed work delivered on time.', 60),
            $this->goal($review, 1, null, 'Mentor a new colleague through handover', 'A supervised handover completed and documented with the project lead.', 40),
        ];
        $this->evidence($goals[0], $recorder, 'Sprint reports for Q1–Q3 attached to the delivery board.', 'Delivery board · sprint reports');
        $this->evidence($goals[1], $recorder, 'Handover checklist signed by both colleagues.', 'Onboarding plan · handover');
        $evaluations = $this->evaluations($review, [$third['id'], $second['id'], $director['id']]);
        $this->scores($evaluations['self'], $goals, [4, 3], $third['member'] ?? $recorder, 'I delivered most sprints on time and supported the handover.');
        $this->scores($evaluations['peer'], $goals, [4, 4], $second['member'] ?? $recorder, 'Reliable delivery and patient mentoring throughout the year.');

        // Released result for last year.
        $done = $this->review($organization->id, 'Annual performance review', 2025, $second['id'], $director['id'], $third['id'], 'Released', '2025-12-31', $recorder);
        $doneGoals = [$this->goal($done, 0, null, 'Stabilise the client portal', 'Portal incidents reduced and documented fixes shipped.', 100)];
        $this->evidence($doneGoals[0], $recorder, 'Incident log shows a 40% reduction over the year.', 'Support desk · incident log');
        $doneEvaluations = $this->evaluations($done, [$second['id'], $third['id'], $director['id']]);
        $this->scores($doneEvaluations['self'], $doneGoals, [4], $second['member'] ?? $recorder, 'The portal is far more stable than at the start of the year.');
        $this->scores($doneEvaluations['peer'], $doneGoals, [4], $third['member'] ?? $recorder, 'Fixes were well documented and easy to follow.');
        $this->scores($doneEvaluations['manager'], $doneGoals, [4], $recorder, 'Clear ownership of the portal and steady improvement.');
        if (! ReviewDecision::query()->where('appraisal_id', $done->id)->exists()) {
            ReviewDecision::create([
                'organization_id' => $organization->id, 'appraisal_id' => $done->id, 'decided_by' => $recorder,
                'previous_score' => null, 'new_score' => '4.000000', 'reason' => 'All three reviewers agree the objective was exceeded, supported by the incident log.',
                'bonus' => '150000.0000', 'currency' => $organization->currency, 'development_plan' => 'Lead the portal accessibility review next year.',
                'decided_at' => '2026-01-20 10:00:00', 'level' => 4, 'leave_days' => 24, 'reference' => 'Support desk · incident log 2025',
                'message' => 'Thank you for reviewing the year with your colleagues. We have considered the agreed objectives and supporting evidence.',
            ]);
            $done->forceFill(['final_score' => '4.000000', 'status' => 'decided'])->save();
        }
    }

    private function review(int $organizationId, string $name, int $year, int $employee, int $manager, int $peer, string $phase, string $deadline, int $recorder): Appraisal
    {
        $cycle = ReviewCycle::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'name' => $name, 'year' => $year],
            ['starts' => $year.'-01-01', 'ends' => $deadline, 'status' => 'open', 'annual_plan_id' => null],
        );

        return Appraisal::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'cycle_id' => $cycle->id, 'employee_id' => $employee],
            ['manager_id' => $manager, 'peer_id' => $peer, 'status' => 'in_review', 'phase' => $phase, 'deadline' => $deadline, 'labels' => ReviewFlow::DEFAULT_LABELS, 'opened_by' => $recorder],
        );
    }

    private function goal(Appraisal $appraisal, int $position, ?int $indicator, string $title, string $result, int $weight): EmployeeGoal
    {
        return EmployeeGoal::query()->firstOrCreate(
            ['organization_id' => $appraisal->organization_id, 'appraisal_id' => $appraisal->id, 'position' => $position],
            ['indicator_id' => $indicator, 'title' => $title, 'result' => $result, 'weight' => $weight],
        );
    }

    private function evidence(EmployeeGoal $goal, int $by, string $note, string $reference): void
    {
        GoalEvidence::query()->firstOrCreate(
            ['organization_id' => $goal->organization_id, 'goal_id' => $goal->id, 'comment' => $note],
            ['submitted_by' => $by, 'reference' => $reference, 'shared' => true],
        );
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $reviewers  self, peer, manager employee ids
     * @return array<string, Evaluation>
     */
    private function evaluations(Appraisal $appraisal, array $reviewers): array
    {
        $out = [];
        foreach (['self', 'peer', 'manager'] as $i => $perspective) {
            $out[$perspective] = Evaluation::query()->firstOrCreate(
                ['organization_id' => $appraisal->organization_id, 'appraisal_id' => $appraisal->id, 'perspective' => $perspective],
                ['reviewer_id' => $reviewers[$i], 'weight' => ReviewFlow::DEFAULT_WEIGHTS[$i]],
            );
        }

        return $out;
    }

    /**
     * @param  list<EmployeeGoal>  $goals
     * @param  list<int>  $scores
     */
    private function scores(Evaluation $evaluation, array $goals, array $scores, int $by, string $note): void
    {
        foreach ($goals as $i => $goal) {
            GoalScore::query()->firstOrCreate(
                ['organization_id' => $evaluation->organization_id, 'evaluation_id' => $evaluation->id, 'goal_id' => $goal->id],
                ['score' => $scores[$i], 'feedback' => $note],
            );
        }
        if ($evaluation->submitted_at === null) {
            $evaluation->forceFill(['submitted_at' => now(), 'recorded_by' => $by])->save();
        }
    }
}
