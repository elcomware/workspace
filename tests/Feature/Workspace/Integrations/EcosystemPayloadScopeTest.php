<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\EnsureStandardLanes;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Task;
use Modules\Integrations\Actions\RegisterIntegration;
use Modules\Integrations\Models\ExternalTask;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Opportunity;

it('only serializes a client journey when that guide view is requested', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Scoped Guide', 'scoped-guide');
    $actor = $org->memberships()->sole();
    $member = User::factory()->create();
    Membership::create(['organization_id' => $org->id, 'user_id' => $member->id, 'status' => 'active']);
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Guide account', 'kind' => 'company', 'status' => 'active']);
    $contact = Contact::create(['organization_id' => $org->id, 'account_id' => $account->id, 'name' => 'Guide contact sentinel']);
    $pipeline = app(EnsureDefaultPipeline::class)->handle($org);
    Opportunity::create([
        'organization_id' => $org->id, 'account_id' => $account->id, 'contact_id' => $contact->id,
        'stage_id' => $pipeline->stages()->firstOrFail()->id, 'owner_id' => $actor->id,
        'title' => 'Guide opportunity sentinel', 'needs' => 'Guide needs sentinel', 'outputs' => '',
        'forecast' => '12345', 'currency' => 'XOF',
    ]);
    $project = Project::create([
        'organization_id' => $org->id, 'account_id' => $account->id, 'code' => 'GUIDE-01',
        'name' => 'Guide project sentinel', 'manager_id' => $actor->id, 'status' => 'active',
        'stage' => 'Develop', 'starts' => today()->toDateString(), 'currency' => 'XOF',
    ]);
    app(EnsureStandardLanes::class)->handle($org->id, $project->id);
    $columnId = DB::table('board_columns')->where('organization_id', $org->id)
        ->where('project_id', $project->id)->where('name', 'Done')->soleValue('id');
    $task = Task::create([
        'organization_id' => $org->id, 'project_id' => $project->id, 'column_id' => $columnId,
        'title' => 'Guide task sentinel', 'description' => 'Guide private task description', 'priority' => 3,
        'position' => 1, 'done_at' => now(),
    ]);
    $integration = app(RegisterIntegration::class)->handle($org, $actor, 'slack', 'Synthetic Integration', 'vault://test/integration');
    $url = '/work/scoped-guide/integrations';
    $link = ['integration_id' => $integration->id, 'task_id' => $task->id, 'external_id' => 'guide-task-link'];
    $this->actingAs($member)->post($url.'/external-tasks', $link)->assertForbidden();
    $this->actingAs($owner)->post($url.'/external-tasks', $link)->assertRedirect()->assertSessionHasNoErrors();
    expect(ExternalTask::query()->where('organization_id', $org->id)->sole()->task_id)->toBe($task->id);

    $fullGraph = static fn (array $query): bool => str_contains($query['query'], '"tasks"."description"')
        && str_contains($query['query'], '"sprints"."number"');
    $read = function (string $query) use ($url): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get($url.$query)->assertOk();
            $statements = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        return [$response, $statements];
    };

    foreach ([$owner, $member] as $viewer) {
        $this->actingAs($viewer);
        foreach (['', '?view=log', '?view=unknown&tab=journey'] as $query) {
            [$response, $statements] = $read($query);
            $response->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('ecosystem')
                ->missing('externalTasks')
                ->missing('tasks')
                ->where('canManage', $viewer->is($owner)))
                ->assertDontSee('Guide opportunity sentinel')
                ->assertDontSee('Guide contact sentinel')
                ->assertDontSee('Guide task sentinel')
                ->assertDontSee('guide-task-link');
            $journeyQueries = array_filter($statements, static fn (array $entry): bool => str_contains($entry['query'], 'opportunities') && str_contains($entry['query'], 'accounts'));
            expect($journeyQueries)->toBe([])
                ->and(array_filter($statements, $fullGraph))->toBe([])
                ->and(array_filter($statements, static fn (array $entry): bool => str_contains($entry['query'], '"external_tasks"')))->toBe([]);
        }
        [$map, $statements] = $read('?view=ecosystem');
        $map->assertInertia(fn (AssertableInertia $page) => $page
            ->has('ecosystem.published')
            ->where('ecosystem.activeProjects', 1)
            ->missing('ecosystem.journeys')
            ->missing('externalTasks')
            ->missing('tasks'))
            ->assertDontSee('Guide needs sentinel')
            ->assertDontSee('Guide task sentinel');
        expect(array_filter($statements, $fullGraph))->toBe([])
            ->and(array_filter($statements, static fn (array $entry): bool => str_contains($entry['query'], '"external_tasks"')))->toBe([]);

        [$journey, $statements] = $read('?view=ecosystem&tab=journey');
        $journey->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ecosystem.journeys.0.title', 'Guide opportunity sentinel')
            ->where('ecosystem.journeys.0.contact', 'Guide contact sentinel')
            ->where('ecosystem.journeys.0.project.phase', 'Develop')
            ->where('ecosystem.journeys.0.project.lead', $owner->name)
            ->where('ecosystem.journeys.0.project.tasksTotal', 1)
            ->where('ecosystem.journeys.0.project.tasksDone', 1)
            ->where('ecosystem.canReadFinance', $viewer->is($owner))
            ->missing('ecosystem.published')
            ->missing('externalTasks')
            ->missing('tasks'));
        expect(array_filter($statements, $fullGraph))->not->toBe([]);
    }
    $this->actingAs($member)->get('/work/scoped-guide/finance')->assertForbidden();
    $this->actingAs(User::factory()->create())->get($url.'?view=ecosystem&tab=journey')->assertNotFound();
    Http::assertNothingSent();
});

it('excludes completed and closed projects from the active map count irrespective of status case', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Map Count', 'map-count');
    $member = $org->memberships()->sole();
    $account = Account::create(['organization_id' => $org->id, 'name' => 'Count account', 'kind' => 'company', 'status' => 'active']);
    foreach (['completed', 'Closed', 'active', 'Cancelled', 'ARCHIVED'] as $index => $status) {
        Project::create([
            'organization_id' => $org->id, 'account_id' => $account->id, 'code' => 'PR-'.$index,
            'name' => 'Map project '.$index, 'manager_id' => $member->id, 'status' => $status,
            'starts' => now()->toDateString(), 'currency' => 'XOF',
        ]);
    }
    $this->actingAs($owner)->get('/work/map-count/integrations?view=ecosystem')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('ecosystem.activeProjects', 1));
});
