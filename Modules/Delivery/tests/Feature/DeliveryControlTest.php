<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\ClientNews;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('persists Delivery board and control records on a new project', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Delivery Studio', 'delivery-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $base = '/work/delivery-studio';
    post($base.'/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post($base.'/delivery/desk/projects', ['name' => 'Pilot', 'account_id' => $account, 'manager_id' => $owner->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $project = Project::query()->sole();
    expect($project->columns()->count())->toBe(5);
    $id = $project->id;
    post($base."/delivery/desk/projects/$id/tasks", ['title' => 'First task', 'lane' => 'To do', 'priority' => 'Medium', 'points' => 3, 'sprint' => 'Sprint 1'])->assertRedirect()->assertSessionHasNoErrors();
    $task = $project->tasks()->sole();
    post($base.'/delivery/desk/tasks/'.$task->id, ['lane' => 'Review'])->assertRedirect()->assertSessionHasNoErrors();
    expect($task->refresh()->column_id)->toBe($project->columns()->where('name', 'Review')->sole()->id);
    $url = $base."/delivery/projects/$id/control/";
    $today = today()->toDateString();
    $due = today()->addMonth()->toDateString();
    $charter = ['start' => $today, 'finish' => $due, 'sponsor' => 'Client', 'outcome' => 'Training', 'acceptance' => 'Signed off', 'budget' => 100000, 'rate' => 500, 'hours' => 2, 'daily' => 8, 'review' => 20, 'quality' => 95];
    post($url.'baseline', $charter)->assertRedirect()->assertSessionHasNoErrors();
    post($url.'baseline', $charter)->assertSessionHasErrors('baseline');
    post($url.'schedule', ['id' => $task->id, 'start' => $today, 'end' => $due])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'milestone', ['name' => 'Sign off', 'owner' => $owner->id, 'due' => $due])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'log', ['day' => $today, 'title' => 'UAT', 'actual' => 500, 'tested' => 10, 'passed' => 10])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'risk', ['title' => 'Travel', 'owner' => $owner->id, 'due' => $due, 'chance' => 2, 'impact' => 3, 'issue' => false, 'response' => 'Remote', 'status' => 'Open'])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'cell', ['id' => '0-0', 'owner' => $owner->id, 'evidence' => 'Signed', 'state' => 'Verified'])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'change', ['days' => 2, 'budget' => 500, 'reason' => 'More testing'])->assertRedirect()->assertSessionHasNoErrors();
    get($base."/delivery?view=control&project=$id")->assertInertia(fn ($page) => $page->where('control.baseline.sponsor', 'Client')->where('control.schedule.0.start', $today)->where('control.checks.0.title', 'UAT')->where('control.risks.0.title', 'Travel')->where('control.milestones.0.name', 'Sign off')->where('control.cells.0.state', 'Verified')->where('control.changes.0.days', 2));
    post($url.'decide', ['id' => $project->changeRequests()->sole()->id, 'approve' => true])->assertSessionHasErrors('decision');
    post($base."/delivery/desk/projects/$id/sprint", ['name' => 'Sprint 1', 'goal' => 'Pilot', 'tasks' => [$task->id]])->assertRedirect()->assertSessionHasNoErrors();
    post($url.'review', ['name' => 'Sprint 2', 'goal' => 'Launch', 'learn' => 'Test early', 'action' => 'Invite client', 'move' => true])->assertRedirect()->assertSessionHasNoErrors();
    expect($task->refresh()->sprint_id)->toBe($project->sprints()->where('name', 'Sprint 2')->sole()->id);
    $work = $base."/delivery/work/$id";
    post($base."/delivery/desk/projects/$id/tasks", ['title' => 'Second task', 'lane' => 'Review', 'priority' => 'Medium', 'points' => 2])->assertSessionHasNoErrors();
    $other = $project->tasks()->where('title', 'Second task')->sole();
    post($work, ['task' => $other->id, 'patch' => ['lane' => 'Review'], 'before' => $task->id])->assertSessionHasNoErrors();
    expect($project->tasks()->pluck('id')->all())->toBe([$other->id, $task->id]);
    post($work, ['task' => $other->id, 'patch' => ['lane' => 'Review'], 'before' => null])->assertSessionHasNoErrors();
    expect($project->tasks()->pluck('id')->all())->toBe([$task->id, $other->id]);
    $update = ['publish' => true, 'title' => 'Project news', 'summary' => 'Early preview'];
    post($work, $update + ['versions' => [999]])->assertSessionHasErrors('versions');
    post($work, $update + ['scheduled' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
    $feed = app(ClientNews::class);
    expect(array_column($feed->feed($org->id, $id, true), 'title'))->toContain('Project news')
        ->and(array_column($feed->feed($org->id, $id), 'title'))->not->toContain('Project news');
    post($url.'close', ['recipient' => 'Client', 'handover' => 'Guide', 'lessons' => 'Follow up'])->assertSessionHasErrors('close');
});
