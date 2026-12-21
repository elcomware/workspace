<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Delivery\Actions\AddTaskDependency;
use Modules\Delivery\Actions\CreateBaseline;
use Modules\Delivery\Actions\CreateDeliverable;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\CreateTask;
use Modules\Delivery\Actions\LogTimeEntry;
use Modules\Delivery\Actions\PublishDeliverableVersion;
use Modules\Delivery\Actions\RaiseChangeRequest;
use Modules\Delivery\Actions\RecordForecast;
use Modules\Delivery\Actions\RecordProjectRisk;
use Modules\Delivery\Actions\UpsertControlReview;
use Modules\Delivery\Models\BoardColumn;
use Modules\Delivery\Models\ControlDomain;
use Modules\Delivery\Models\ProjectPhase;
use Modules\Delivery\Services\DeliveryDashboardData;
use Modules\Media\Models\Asset;
use Modules\Sales\Actions\CreateAccount;

it('installs all 16 delivery tables', function () {
    $tables = [
        'projects',
        'project_members',
        'project_baselines',
        'project_forecasts',
        'project_phases',
        'control_domains',
        'control_reviews',
        'sprints',
        'board_columns',
        'tasks',
        'task_dependencies',
        'time_entries',
        'project_risks',
        'change_requests',
        'deliverables',
        'deliverable_versions',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('tracks baseline variance, control reviews, prevents task dependency cycles, and publishes deliverable versions', function () {
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Delivery Studio', 'delivery-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $account = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Example Ministry',
        'kind' => 'public',
        'status' => 'active',
        'website' => null,
        'country' => 'TG',
        'owner_id' => $actor->id,
    ]);

    $project = app(CreateProject::class)->handle($org, $actor, [
        'account_id' => $account->id,
        'contract_id' => null,
        'code' => 'PRJ-MIN-01',
        'name' => 'Portal Rollout',
        'manager_id' => $actor->id,
        'status' => 'active',
        'starts' => '2026-01-01',
        'ends' => '2026-06-30',
        'currency' => 'XOF',
    ]);

    // Baseline & forecast variance calculation
    $baseline = app(CreateBaseline::class)->handle($org, $actor, $project, [
        'budget' => '1000000',
        'target_finish' => '2026-06-01',
        'quality_target' => '90',
    ]);
    app(RecordForecast::class)->handle($org, $actor, $baseline, [
        'measured_on' => '2026-02-15',
        'estimated_cost' => '1150000',
        'estimated_finish' => '2026-06-11',
        'quality_score' => '86',
        'explanation' => 'Extra integration testing.',
    ]);

    // Phase × control domain review
    $phase = ProjectPhase::query()->where('project_id', $project->id)->firstOrFail();
    $domain = ControlDomain::query()->where('organization_id', $org->id)->firstOrFail();
    app(UpsertControlReview::class)->handle($org, $actor, [
        'phase_id' => $phase->id,
        'domain_id' => $domain->id,
        'status' => 'amber',
        'findings' => 'Monitor API sign-off.',
    ]);

    // Tasks & cycle detection
    $column = BoardColumn::query()->where('project_id', $project->id)->firstOrFail();
    $createTask = app(CreateTask::class);
    $taskA = $createTask->handle($org, $actor, $project, [
        'column_id' => $column->id, 'phase_id' => $phase->id, 'title' => 'Task A',
        'description' => null, 'assignee_id' => $actor->id, 'priority' => 2,
        'points' => 3, 'starts' => null, 'ends' => null,
    ]);
    $taskB = $createTask->handle($org, $actor, $project, [
        'column_id' => $column->id, 'phase_id' => $phase->id, 'title' => 'Task B',
        'description' => null, 'assignee_id' => $actor->id, 'priority' => 3,
        'points' => 5, 'starts' => null, 'ends' => null,
    ]);

    $addDep = app(AddTaskDependency::class);
    $addDep->handle($org, $actor, $taskB, $taskA->id);

    // Self-dependency rejected
    expect(fn () => $addDep->handle($org, $actor, $taskA, $taskA->id))
        ->toThrow(ValidationException::class);

    // Circular dependency rejected (A -> B when B -> A)
    expect(fn () => $addDep->handle($org, $actor, $taskA, $taskB->id))
        ->toThrow(ValidationException::class);

    // Time entry bounds
    expect(fn () => app(LogTimeEntry::class)->handle($org, $actor, $taskA, [
        'worked_on' => '2026-02-01', 'minutes' => 0, 'billable' => true,
    ]))->toThrow(ValidationException::class);

    app(LogTimeEntry::class)->handle($org, $actor, $taskA, [
        'worked_on' => '2026-02-01', 'minutes' => 120, 'billable' => true,
    ]);

    // Risk & change request (creates ApprovalRequest automatically)
    app(RecordProjectRisk::class)->handle($org, $actor, $project, [
        'owner_id' => $actor->id, 'description' => 'Vendor delay',
        'likelihood' => 3, 'impact' => 4, 'response' => 'Buffer 2 weeks', 'status' => 'open',
    ]);
    $change = app(RaiseChangeRequest::class)->handle($org, $actor, $project, [
        'details' => 'Add French export', 'cost_delta' => '50000', 'days_delta' => 5,
    ]);
    expect($change->approval_id)->toBeGreaterThan(0);

    // Deliverable & published version
    $asset = Asset::create([
        'organization_id' => $org->id,
        'disk' => 'local',
        'object_key' => 'deliverables/spec-v1.pdf',
        'original_name' => 'spec-v1.pdf',
        'media_type' => 'application/pdf',
        'bytes' => 2048,
        'sha256' => hash('sha256', 'spec-v1'),
        'scan_status' => 'clean',
        'uploaded_by' => $actor->id,
    ]);
    $deliverable = app(CreateDeliverable::class)->handle($org, $actor, $project, [
        'output_id' => null, 'title' => 'Architecture Spec', 'due_on' => '2026-04-01', 'status' => 'draft',
    ]);
    $version = app(PublishDeliverableVersion::class)->handle($org, $actor, $deliverable, $asset->id);
    expect($version->revision)->toBe(1);
    expect($version->published_at)->not->toBeNull();

    // Verify exact variance math from DeliveryDashboardData
    $dashboard = app(DeliveryDashboardData::class)->forOrganization($org, $actor);
    /** @var array<int, array{baselines: array<int, array{latest_forecast: array{cost_variance: string, finish_variance_days: int, quality_variance: string}}>}> $projects */
    $projects = $dashboard['projects'];
    $latest = $projects[0]['baselines'][0]['latest_forecast'];
    expect($latest['cost_variance'])->toBe('150000.00');
    expect($latest['finish_variance_days'])->toBe(10);
    expect($latest['quality_variance'])->toBe('-4.00');

    $this->actingAs($founder)
        ->get("/work/{$org->slug}/delivery")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('delivery/index')
            ->where('stats.active_projects', 1)
            ->where('stats.published_deliverables', 1)
        );
});

it('enforces cross-organisation isolation and delivery.manage RBAC', function () {
    $founderA = User::factory()->create();
    $founderB = User::factory()->create();
    $memberA = User::factory()->create();

    $orgA = app(BootstrapOrganization::class)->handle($founderA, 'Deliv A', 'deliv-a', 'XOF');
    app(BootstrapOrganization::class)->handle($founderB, 'Deliv B', 'deliv-b', 'XOF');
    $actorA = Membership::query()->where('organization_id', $orgA->id)->firstOrFail();

    $viewer = Membership::create(['organization_id' => $orgA->id, 'user_id' => $memberA->id, 'status' => 'active']);
    $role = Role::query()->where('organization_id', $orgA->id)->where('code', 'member')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($orgA, $actorA, [
        'member_id' => $viewer->id, 'role_id' => $role->id, 'starts' => now()->subMinute()->toDateTimeString(),
    ]);

    $this->actingAs($founderB)->get("/work/{$orgA->slug}/delivery")->assertNotFound();
    $this->actingAs($memberA)->post("/work/{$orgA->slug}/delivery/projects", [
        'account_id' => 1, 'code' => 'X', 'name' => 'X', 'manager_id' => $viewer->id,
        'status' => 'active', 'starts' => '2026-01-01', 'currency' => 'XOF',
    ])->assertForbidden();
});
