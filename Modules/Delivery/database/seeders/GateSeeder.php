<?php

namespace Modules\Delivery\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;

final class GateSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::where('slug', 'elcomware-studio')->firstOrFail();
        foreach (Project::where('organization_id', $org->id)->whereIn('code', ['LOM-01', 'SAV-02'])->with('phases')->get() as $project) {
            $academy = $project->code === 'LOM-01';
            $titles = $academy ? ['Admissions workflow map', 'Bilingual application form', 'Registrar training pack'] : ['Shipment data inventory', 'Dispatch dashboard', 'Pilot handover guide'];
            $criteria = $academy ? ['All interview stages mapped with named owners', 'Submit a complete application in both languages', 'Registrar can process an application unassisted'] : ['Source and refresh frequency documented for every feed', 'Reconcile five shipments with dispatch logs', 'Dispatch supervisor signs off the pilot exercise'];
            foreach ($project->phases as $index => $phase) {
                if (DB::table('phase_gates')->where('phase_id', $phase->id)->exists()) {
                    continue;
                }
                $due = ($phase->ends ?? $phase->starts)->toDateString();
                $item = ['title' => $titles[$index] ?? $phase->name.' review', 'criteria' => $criteria[$index] ?? 'Project sponsor accepts the phase outputs', 'format' => $index === 1 ? 'Interactive prototype' : 'PDF', 'owner' => $project->manager_id, 'due' => $due, 'shared' => true, 'value' => 500000, 'description' => 'Review with '.($academy ? 'admissions' : 'dispatch').' leads.'];
                $approved = $index === 0 && $project->phases->count() > 1;
                DB::table('phase_gates')->insert(['organization_id' => $org->id, 'project_id' => $project->id, 'phase_id' => $phase->id, 'revision' => 1, 'name' => $phase->name, 'starts' => $phase->starts->toDateString(), 'ends' => $due, 'position' => $phase->position, 'items' => json_encode([$item], JSON_THROW_ON_ERROR), 'checks' => '[]', 'shared' => true, 'approval' => true, 'author_id' => $project->manager_id, 'decision' => $approved ? 'Go' : null, 'response' => $approved ? 'Approved' : null, 'comment' => $approved ? 'Scope confirmed at the kickoff review.' : null, 'responded_at' => $approved ? now() : null]);
            }
        }
    }
}
