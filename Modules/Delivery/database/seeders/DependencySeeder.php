<?php

namespace Modules\Delivery\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\TaskDependency;

final class DependencySeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $projects = Project::query()->where('organization_id', Organization::where('slug', 'elcomware-studio')->value('id'))->whereIn('code', ['LOM-01', 'SAV-02'])->with('tasks.dependencies')->get();
        foreach ($projects as $p) {
            if ($p->tasks->contains(fn ($t) => $t->dependencies->isNotEmpty())) {
                continue;
            }
            $pairs = $p->code === 'LOM-01' ? [
                ['Audit stakeholder requirements', 'Design bilingual admissions form', 'FS', 1],
                ['Audit stakeholder requirements', 'Configure role matrix & portal access', 'FS', 0],
                ['Design bilingual admissions form', 'Build the application status emails', 'SS', 2],
                ['Configure role matrix & portal access', 'Prepare the admissions handover checklist', 'FF', 1],
                ['Build the application status emails', 'Prepare launch training deck', 'FS', 1],
            ] : [
                ['Map the shipment data sources', 'Draft the pilot dashboard wireframes', 'FS', 0],
                ['Interview the dispatch supervisors', 'Draft the pilot dashboard wireframes', 'FS', 1],
            ];
            $tasks = $p->tasks->keyBy('title');
            foreach ($pairs as [$a,$b,$type,$lag]) {
                if (isset($tasks[$a],$tasks[$b])) {
                    TaskDependency::firstOrCreate(['organization_id' => $p->organization_id, 'task_id' => $tasks[$b]->id, 'predecessor_id' => $tasks[$a]->id], ['lag_days' => $lag, 'dependency_type' => $type]);
                }
            }
        }
    }
}
