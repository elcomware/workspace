<?php

namespace Modules\Delivery\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectPhase;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::where('slug', 'elcomware-studio')->firstOrFail();
        foreach (Project::where('organization_id', $org->id)->whereIn('code', ['LOM-01', 'SAV-02'])->get() as $p) {
            $scope = ['organization_id' => $org->id, 'project_id' => $p->id];
            if (DB::table('project_charters')->where($scope)->exists()) {
                continue;
            }
            $base = $p->baselines()->first() ?? $p->baselines()->create(['organization_id' => $org->id, 'revision' => 1, 'budget' => 8800000, 'target_finish' => $p->ends, 'quality_target' => 95]);
            DB::table('project_charters')->insert($scope + ['baseline_id' => $base->id, 'starts' => $p->starts, 'sponsor' => $p->code === 'LOM-01' ? 'Admissions director' : 'Head of dispatch', 'outcome' => $p->description ?? $p->name, 'acceptance' => 'Pilot team completes the end-to-end workflow and signs the handover record.', 'hourly_rate' => 25000, 'hours_per_point' => 5, 'daily_hours' => 18, 'review_percent' => 15, 'approved_at' => now(), 'approved_by' => $p->manager_id]);
            $start = $p->starts->copy();
            foreach (['Discovery & Architecture', 'Implementation', 'Pilot & handover'] as $i => $name) {
                $end = $i === 2 ? $base->target_finish : $start->copy()->addDays($i === 0 ? 14 : 40);
                $phase = ProjectPhase::firstOrCreate($scope + ['position' => $i], ['name' => $name, 'starts' => $start, 'ends' => $end]);
                $total = (float) $base->budget * [0.2, 0.6, 0.2][$i];
                $phase->forceFill(['allocations' => json_encode(['Labour' => $total * 0.8, 'Services' => $total * 0.15, 'Reserve' => $total * 0.05])])->save();
                $start = ($phase->ends ?? $end)->copy()->addDay();
            }
            foreach ($p->tasks as $i => $task) {
                $phase = $p->phases[min(2, (int) floor($i * 3 / $p->tasks->count()))];
                $task->forceFill(['phase_id' => $phase->id, 'starts' => ($task->ends ?? $p->starts)->copy()->subDays(3)])->save();
                if ($i < 3) {
                    DB::table('time_entries')->insert(['organization_id' => $org->id, 'task_id' => $task->id, 'member_id' => $task->assignee_id ?? $p->manager_id, 'worked_on' => today()->subDays($i), 'minutes' => 360, 'billable' => true]);
                }
            }
            DB::table('project_milestones')->insert($scope + ['name' => $p->code === 'LOM-01' ? 'Admissions walkthrough' : 'Dispatch data validation', 'due_on' => today()->addDays(7), 'owner_id' => $p->manager_id]);
        }
    }
}
