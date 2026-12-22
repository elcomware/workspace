<?php

namespace Modules\Delivery\Database\Seeders;

use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\WriteRegister;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\RegisterData;

class RegisterSeeder extends Seeder
{
    public function run(WriteRegister $write): void
    {
        DemoData::assertAllowed();

        foreach (Project::where('organization_id', DB::table('organizations')->where('slug', 'elcomware-studio')->value('id'))->whereIn('code', ['LOM-01', 'SAV-02'])->get() as $p) {
            if (DB::table('delivery_records')->where('project_id', $p->id)->exists()) {
                continue;
            }
            $school = $p->code === 'LOM-01';
            $manager = $p->manager;
            $owner = ['owner' => (string) $manager->id];
            $org = $manager->organization;
            foreach (RegisterData::processes() as $key => $row) {
                $status = match ($row[2]) {
                    'Initiating' => 'Verified','Planning' => $school ? 'Done' : 'In progress','Executing' => $school ? 'In progress' : 'Not started',default => 'Not started'
                };
                $data = $owner;
                if ($key === '12.2') {
                    $status = 'Not applicable';
                    $data['reason'] = 'All implementation work is in house.';
                }
                if (in_array($status, ['Verified', 'Done'])) {
                    $data['evidence'] = $row[7].' reviewed at the kickoff workshop.';
                }
                $write->handle($org, $p, $manager, compact('status', 'data') + ['kind' => 'Process', 'process' => $key]);
            }
            foreach ([
                ['Risk', $school ? 'Sandbox access may delay testing' : 'GPS feeds may arrive late', 'Confirm provider availability before pilot testing.', true, '11.2', ['probability' => '4', 'impact' => '5', 'strategy' => 'Mitigate', 'category' => 'Supplier', 'cause' => 'Provider onboarding delay', 'effect' => 'Pilot slips by one week', 'trigger' => 'No response in two days', 'residual' => '8', 'review' => now()->addDays(3)->toDateString()]],
                ['Risk', $school ? 'Translation review capacity' : 'Source data quality', 'Check sample records first.', false, '11.3', ['probability' => '2', 'impact' => '3', 'strategy' => 'Accept']],
                ['Issue', $school ? 'Missing test credentials' : 'Depot IDs do not match', 'Request a verified sample from the operations team.', true, '4.3', []],
                ['Decision', $school ? 'Choose interview reminder channel' : 'Select pilot depot', 'Confirm at the next steering meeting.', true, '4.6', []],
                ['Change', $school ? 'Add a training session' : 'Extend pilot validation', 'Allow two additional days for team feedback.', true, '4.6', ['days' => '2', 'cost' => '75000', 'scope' => 'Extra workshop']],
            ] as [$kind,$title,$summary,$shared,$process,$data]) {
                $write->handle($org, $p, $manager, compact('kind', 'title', 'summary', 'shared', 'process') + ['status' => 'Open', 'data' => $owner + $data]);
            }
        }
    }
}
