<?php

namespace Modules\Delivery\Database\Seeders;

use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\UpdateTask;
use Modules\Delivery\Models\Project;

/** The two demo checkpoints are relative to kickoff, including on an older demo install. */
final class DiscoveryActualsSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $project = Project::where('organization_id', DB::table('organizations')->where('slug', 'elcomware-studio')->value('id'))->where('code', 'LOM-01')->first();
        if (! $project || ! $project->tasks()->where('title', 'Audit stakeholder requirements')->exists()) {
            return;
        }

        DB::transaction(function () use ($project) {
            $logs = [
                [3, 'Admissions workshop and bilingual facilitation', 720000],
                [8, 'Prototype hosting and translation services', 480000],
            ];
            if ($project->starts->copy()->addDays(12)->lte(today())) {
                $logs[] = [12, 'Discovery review and accessibility services', 400000];
                foreach ([['Confirm interview findings', 'Done', 1, 11], ['Validate translated interview notes', 'To do', 1, 14]] as [$title,$lane,$points,$day]) {
                    $date = $project->starts->copy()->addDays($day);
                    $project->tasks()->firstOrCreate(['title' => $title], [
                        'organization_id' => $project->organization_id, 'column_id' => UpdateTask::column($project, $lane)->id,
                        'phase_id' => $project->phases()->orderBy('position')->value('id'), 'assignee_id' => $project->manager_id,
                        'points' => $points, 'priority' => UpdateTask::PRIORITIES['Medium'], 'starts' => $date, 'ends' => $date,
                        'position' => $day, 'done_at' => $lane === 'Done' ? $date : null,
                    ]);
                }
            }
            // Break down the original demo invoices into purchased services and work sessions.
            $tasks = $project->tasks()->whereIn('title', ['Audit stakeholder requirements', 'Design bilingual admissions form', 'Configure role matrix & portal access'])->orderBy('id')->get();
            if ($tasks->count() !== 3) {
                return;
            }
            foreach ($logs as [$day,$title,$cost]) {
                $expense = [3 => 120000, 8 => 80000, 12 => 100000][$day];
                $sessions = [3 => 6, 8 => 4, 12 => 3][$day];
                $old = ['project_id' => $project->id, 'title' => $title, 'logged_on' => $project->starts->copy()->addDays($day)->toDateString()];
                $existing = DB::table('project_delivery_logs')->where($old)->first();
                if ($existing && (float) $existing->cost !== (float) $cost) {
                    continue;
                }
                if ($existing) {
                    DB::table('project_delivery_logs')->where('id', $existing->id)->update(['cost' => $expense]);
                }
                for ($i = 0; $i < $sessions; $i++) {
                    $task = $tasks[$i % 3];
                    DB::table('time_entries')->insert(['organization_id' => $project->organization_id, 'task_id' => $task->id, 'member_id' => $task->assignee_id ?? $project->manager_id, 'worked_on' => $project->starts->copy()->addDays($day - $i)->toDateString(), 'minutes' => 240, 'billable' => true]);
                }
                $cost = $expense;
                $entry = ['project_id' => $project->id, 'organization_id' => $project->organization_id, 'title' => $title];
                if (! DB::table('project_delivery_logs')->where($entry)->exists()) {
                    DB::table('project_delivery_logs')->insert($entry + ['member_id' => $project->manager_id, 'logged_on' => $project->starts->copy()->addDays($day), 'cost' => $cost, 'checks_run' => 0, 'checks_passed' => 0]);
                }
            }
        });
    }
}
