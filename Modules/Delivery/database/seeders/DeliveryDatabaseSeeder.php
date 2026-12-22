<?php

namespace Modules\Delivery\Database\Seeders;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Delivery\Actions\EnsureStandardLanes;
use Modules\Delivery\Actions\ResolveSprint;
use Modules\Delivery\Actions\UpdateTask;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Sprint;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Models\VersionComment;

/**
 * Idempotent demo data for the v11 delivery desk: every project gets the five
 * board lanes, an active sprint and tasks across the lanes; the Lomé project
 * has client review open with a shared version and comments.
 */
class DeliveryDatabaseSeeder extends Seeder
{
    /** @var array<string, array{stage: string, access: bool, description: string, sprint: string, goal: string, tasks: list<array{0: string, 1: string, 2: string, 3: int, 4: string, 5: int, 6?: string}>}> */
    private const array PLAN = [
        'LOM-01' => [
            'stage' => 'Develop',
            'access' => true,
            'description' => 'Bring applications, interviews and admissions into one bilingual workflow for families and the admissions team. Handover includes the admin guide and a training session.',
            'sprint' => 'Sprint 2',
            'goal' => 'Test a complete application with the admissions team.',
            // title, lane, assignee (member name), points, priority, due offset (days), blocker
            'tasks' => [
                ['Audit stakeholder requirements', 'Done', 'Kofi Agbeko', 3, 'Medium', -4],
                ['Design bilingual admissions form', 'In progress', 'Kofi Agbeko', 5, 'High', 4],
                ['Configure role matrix & portal access', 'Review', 'Nadia Ouedraogo', 3, 'Medium', 2],
                ['Prepare launch training deck', 'Backlog', 'Nadia Ouedraogo', 2, 'Low', 12],
                ['Review the interview schedule', 'To do', 'Amina Mensah', 2, 'High', 1],
                ['Prepare the admissions handover checklist', 'To do', 'Nadia Ouedraogo', 2, 'Medium', 3],
                ['Check the delivery milestone against the contract', 'To do', 'Kofi Agbeko', 2, 'Medium', 4],
                ['Build the application status emails', 'In progress', 'Amina Mensah', 5, 'Medium', 6],
                ['Connect the payment provider sandbox', 'To do', 'Kofi Agbeko', 3, 'High', 5, 'Waiting for sandbox keys from the client'],
            ],
        ],
        'SAV-02' => [
            'stage' => 'Discover',
            'access' => false,
            'description' => 'Discovery for a logistics control tower: map the data sources, agree the first dashboards and plan the pilot.',
            'sprint' => 'Sprint 1',
            'goal' => 'Agree the pilot scope and the first three dashboards.',
            'tasks' => [
                ['Map the shipment data sources', 'In progress', 'Kofi Agbeko', 3, 'High', 8],
                ['Interview the dispatch supervisors', 'To do', 'Nadia Ouedraogo', 2, 'Medium', 10],
                ['Draft the pilot dashboard wireframes', 'Backlog', 'Amina Mensah', 5, 'Medium', 20],
                ['Confirm hosting constraints', 'Review', 'Kofi Agbeko', 1, 'Low', 6],
            ],
        ],
    ];

    public function run(): void
    {
        DemoData::assertAllowed();

        $lanes = new EnsureStandardLanes;
        foreach (Project::query()->select(['id', 'organization_id'])->lazyById() as $existing) {
            $lanes->handle($existing->organization_id, $existing->id);
        }
        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        if (! $organization instanceof Organization) {
            return;
        }

        $members = [];
        foreach (Membership::query()->where('organization_id', $organization->id)->with('user')->get() as $membership) {
            $members[$membership->user->name] = $membership->id;
        }

        $sprints = new ResolveSprint;
        $today = Carbon::today();

        foreach (Project::query()->where('organization_id', $organization->id)->get() as $project) {

            $plan = self::PLAN[$project->code] ?? null;
            if ($plan === null) {
                continue;
            }

            $project->forceFill([
                'stage' => $plan['stage'],
                'client_access' => $plan['access'],
                'description' => $project->description ?? $plan['description'],
            ])->save();

            $sprint = $sprints->handle($project, $plan['sprint']);
            if (! $sprint instanceof Sprint) {
                continue;
            }
            Sprint::query()->where('project_id', $project->id)->whereKeyNot($sprint->id)->where('status', 'active')->update(['status' => 'closed']);
            $sprint->forceFill(['status' => 'active', 'goal' => $plan['goal'], 'name' => $plan['sprint']])->save();

            $position = 0;
            foreach ($plan['tasks'] as $row) {
                $column = UpdateTask::column($project, $row[1]);
                $task = Task::query()->firstOrNew(['organization_id' => $organization->id, 'project_id' => $project->id, 'title' => $row[0]]);
                $task->forceFill([
                    'column_id' => $column->id,
                    'sprint_id' => $row[1] === 'Backlog' ? null : $sprint->id,
                    'assignee_id' => $members[$row[2]] ?? null,
                    'points' => $row[3],
                    'priority' => UpdateTask::PRIORITIES[$row[4]],
                    'starts' => null,
                    'ends' => $today->copy()->addDays($row[5])->toDateString(),
                    'blocked' => $row[6] ?? null,
                    'position' => ++$position,
                    'done_at' => $row[1] === 'Done' ? ($task->done_at ?? now()) : null,
                ])->save();
            }
        }

        $this->seedVersions($organization, $members);
        $this->call([PlanSeeder::class, DiscoveryActualsSeeder::class, DependencySeeder::class, RegisterSeeder::class, GateSeeder::class]);
    }

    /** @param array<string, int> $members */
    private function seedVersions(Organization $organization, array $members): void
    {
        $project = Project::query()->where('organization_id', $organization->id)->where('code', 'LOM-01')->first();
        $publisher = $members['Amina Mensah'] ?? null;
        if (! $project instanceof Project || $publisher === null) {
            return;
        }

        $versions = [
            ['Admissions journey', 'https://example.com/lome/admissions-journey', 'Review the first step families take and the documents they need.', 'pending', []],
            ['Brand Identity Guidelines', '/en/', 'Colours, type and the bilingual logo lock-ups for the portal.', 'changes_requested', [
                ['Dr. Yao Kodjo', true, 'Changes requested · Please use the darker blue from our printed prospectus.'],
                ['Amina Mensah', false, 'Thanks, we will update the palette in the next revision.'],
            ]],
        ];

        foreach ($versions as [$title, $url, $description, $status, $comments]) {
            $deliverable = Deliverable::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'project_id' => $project->id, 'title' => $title],
                ['due_on' => ($project->ends ?? Carbon::today())->toDateString(), 'status' => 'in_review', 'output_id' => null],
            );
            $version = DeliverableVersion::query()->firstOrNew(['organization_id' => $organization->id, 'deliverable_id' => $deliverable->id, 'revision' => 1]);
            if (! $version->exists) {
                $version->forceFill([
                    'file_id' => null,
                    'published_by' => $publisher,
                    'published_at' => now(),
                    'url' => $url,
                    'description' => $description,
                    'review_status' => $status,
                ])->save();
            } elseif ($version->url === null && $version->description === null) {
                $version->forceFill(['url' => $url, 'description' => $description, 'published_at' => $version->published_at ?? now()])->save();
            }
            foreach ($comments as [$author, $client, $body]) {
                VersionComment::query()->firstOrCreate(
                    ['organization_id' => $organization->id, 'version_id' => $version->id, 'body' => $body],
                    ['author' => $author, 'from_client' => $client],
                );
            }
        }
    }
}
