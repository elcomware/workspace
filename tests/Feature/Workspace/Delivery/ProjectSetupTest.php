<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\WorkData;
use Modules\Sales\Actions\CreateAccount;

it('starts a tailored project and updates its work plan atomically', function () {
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

    $template = DB::table('delivery_templates')->insertGetId(['organization_id' => $org->id, 'name' => 'Construction', 'settings' => json_encode(['4.1' => ['reason' => 'External charter']])]);
    $fields = ['name' => 'Pilot', 'manager_id' => $actor->id, 'account_id' => $account->id, 'stage' => 'Discover', 'team' => [$actor->id], 'phases' => ['Survey', 'Build'], 'start' => '2026-01-01', 'finish' => '2026-06-01', 'ends' => '2026-06-01', 'approve' => true, 'sponsor' => 'Director', 'acceptance' => 'Inspection complete', 'outcome' => 'Open office', 'budget' => 500000, 'quality' => 95, 'daily' => 8, 'hours' => 4, 'review' => 10, 'rate' => 1000, 'template' => $template];
    $url = '/work/'.$org->slug.'/delivery';
    $this->actingAs($founder)->post($url.'/desk/projects', array_replace($fields, ['team' => [999999]]))->assertSessionHasErrors('team');
    $this->assertDatabaseMissing('projects', ['name' => 'Pilot']);
    $this->post($url.'/desk/projects', $fields)->assertSessionHasNoErrors()->assertRedirect();
    $project = Project::where('name', 'Pilot')->firstOrFail();
    $edit = $url.'/desk/projects/'.$project->id;
    $this->post($edit, ['inline' => true, 'stage' => 'Develop'])->assertSessionHasNoErrors();
    $this->post($edit, ['inline' => true, 'name' => 'Updated'])->assertSessionHasNoErrors();
    $this->post($edit, ['inline' => true, 'stage' => 'Discover'])->assertSessionHasNoErrors();
    expect($project->refresh()->name)->toBe('Updated')->and($project->stage)->toBe('Discover')->and($project->account_id)->toBe($account->id);
    $this->post($edit, ['inline' => true, 'ends' => '2027-01-01'])->assertSessionHasErrors('ends');
    expect($project->phases()->orderBy('position')->pluck('name')->all())->toBe(['Survey', 'Build']);
    $this->assertDatabaseHas('project_members', ['project_id' => $project->id, 'member_id' => $actor->id]);
    $this->assertDatabaseHas('delivery_records', ['project_id' => $project->id, 'process' => '4.1', 'status' => 'Not applicable']);
    $this->assertDatabaseHas('project_charters', ['project_id' => $project->id, 'sponsor' => 'Director']);
    $this->post($url.'/desk/projects/'.$project->id.'/tasks', ['title' => 'Visit', 'lane' => 'To do', 'points' => 2, 'priority' => 'High', 'ends' => '2026-02-12'])->assertSessionHasNoErrors();
    $task = $project->tasks()->firstOrFail();
    $work = $url.'/work/'.$project->id;
    $this->post($work, ['task' => $task->id, 'patch' => ['points' => '5']])->assertSessionHasNoErrors();
    $this->post($work, ['task' => $task->id, 'patch' => ['title' => 'Walkthrough']])->assertSessionHasNoErrors();
    $this->post($work, ['task' => $task->id, 'patch' => ['points' => 2]])->assertSessionHasNoErrors();
    expect($task->refresh()->title)->toBe('Walkthrough')->and($task->points)->toBe(2);
    $this->post($work, ['task' => $task->id, 'patch' => ['points' => 101]])->assertSessionHasErrors('patch.points');
    $this->post($work, ['task' => $task->id, 'patch' => ['project_id' => 123]])->assertSessionHasErrors('patch');
    $task->column->update(['wip_limit' => 1]);
    $fields = ['title' => 'Second visit', 'lane' => 'To do', 'points' => 2, 'priority' => 'High', 'ends' => '2026-02-12'];
    $this->post($url.'/desk/projects/'.$project->id.'/tasks', $fields)->assertSessionHasErrors('lane');
    $fields['lane'] = 'Backlog';
    $this->post($url.'/desk/projects/'.$project->id.'/tasks', $fields)->assertSessionHasNoErrors();
    expect($project->tasks()->count())->toBe(2);
    $this->post($url.'/work/'.$project->id, ['task' => $task->id, 'start' => '2026-02-14', 'end' => '2026-02-15', 'comment' => 'Client available'])->assertSessionHasNoErrors();
    $this->post($url.'/projects/'.$project->id.'/control/allocation', ['phase' => $project->phases->first()->id, 'category' => 'Labour', 'amount' => 50000])->assertSessionHasNoErrors();
    $this->post($url.'/projects/'.$project->id.'/control/milestone', ['owner' => $actor->id, 'name' => 'Design visit', 'due' => '2026-02-14'])->assertSessionHasNoErrors();
    $milestone = DB::table('project_milestones')->where('project_id', $project->id)->first();
    expect((bool) $milestone->shared)->toBeFalse();
    $this->post($url.'/projects/'.$project->id.'/control/milestone-visibility', ['id' => $milestone->id, 'shared' => true])->assertSessionHasNoErrors();
    $this->get($url.'?project='.$project->id)->assertInertia(fn ($page) => $page->where('performance.'.$project->id.'.phases.0.allocations.Labour', 50000)->where('control.milestones.0.shared', true)->has('performance.'.$project->id.'.series', 9));
    $table = http_build_query(['table' => json_encode(['search' => 'ministry', 'perPage' => 1, 'filters' => ['stage' => ['Discover']]])]);
    $this->get($url.'?'.$table)->assertInertia(fn ($page) => $page->where('portfolioPage.state.total', 1)->where('portfolioPage.state.perPage', 1)->where('portfolioPage.ids.0', (string) $project->id)->has('processNames', 49));
    $this->get($url.'?stage=Deploy')->assertInertia(fn ($page) => $page->has('projects', 0)->where('portfolioPage.summary.total', 1)->has('otherProjects', 0));
    $this->getJson($url.'/record-finder?q='.rawurlencode($task->title))->assertOk()->assertJsonFragment(['href' => $url.'?project='.$project->id.'&tab=work&layout=list&task='.$task->id]);
    $data = app(WorkData::class)->forProject($project);
    expect($data['rows'][$task->id]['forecastStart'])->toBe('2026-02-14')->and($data['rows'][$task->id]['baseline'][1])->toBe('2026-02-12');
});
