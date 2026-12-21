<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Models\Project;
use Modules\Sales\Actions\CreateAccount;

it('imports legacy controls once and releases handover only after their resolution', function () {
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
    $this->actingAs($founder)->post($url.'/desk/projects', $fields)->assertSessionHasNoErrors();
    $project = Project::where('name', 'Pilot')->firstOrFail();
    $base = $url.'/projects/'.$project->id;
    $this->post($base.'/control/log', ['title' => 'Review', 'day' => today()->toDateString(), 'actual' => 0, 'tested' => 1, 'passed' => 1])->assertSessionHasNoErrors();
    $close = fn () => $this->post($base.'/control/close', ['recipient' => 'Staff', 'handover' => 'Ready', 'lessons' => 'Document controls']);
    $scope = ['project_id' => $project->id, 'organization_id' => $org->id, 'owner_id' => $actor->id];
    $risk = $scope + ['description' => 'Shortage', 'response' => 'Order early', 'likelihood' => 4, 'impact' => 5, 'status' => 'open', 'review_on' => '2026-04-01'];
    DB::table('project_risks')->insert($risk);
    DB::table('project_risks')->insert($risk + ['is_issue' => true]);
    foreach (['0-0' => 'Verified', '0-1' => 'Planned', '1-1' => 'In progress', '1-0' => 'Verified'] as $key => $state) {
        DB::table('project_control_cells')->insert($scope + ['cell_key' => $key, 'state' => $state, 'evidence' => 'Review '.$key, 'updated_by' => $actor->id]);
    }
    $close()->assertSessionHasErrors('close');
    $this->artisan('delivery:migrate-legacy --dry-run')->expectsOutput('Would import 6 records.')->assertSuccessful();
    $this->assertDatabaseCount('delivery_records', 1);
    $this->artisan('delivery:migrate-legacy')->expectsOutput('Imported 6 records.')->assertSuccessful();
    $this->assertDatabaseCount('delivery_record_history', 7);
    $records = DB::table('delivery_records')->orderBy('id')->get();
    expect($records->where('shared', true))->toBeEmpty()
        ->and($records->where('kind', 'Report'))->toHaveCount(3)
        ->and($records->where('kind', 'Process')->pluck('status', 'process')->all())->toBe(['4.1' => 'Not applicable', '4.2' => 'Not started'])
        ->and(json_decode($records->firstWhere('kind', 'Risk')->data, true))->toMatchArray(['review' => '2026-04-01', 'response' => 'Order early', 'owner' => (string) $actor->id, 'impact' => '5', 'probability' => '4'])
        ->and(json_decode($records->firstWhere('kind', 'Issue')->data)->resolution)->toBe('Order early');
    $close()->assertSessionHasErrors('close');
    $ids = $records->whereIn('status', ['Open', 'In progress', 'Not started'])->pluck('id')->all();
    DB::table('delivery_records')->whereIn('id', $ids)->update(['status' => 'Done', 'data' => '{}', 'revision' => 2]);
    $this->artisan('delivery:migrate-legacy')->expectsOutput('Imported 0 records.')->assertSuccessful();
    $this->assertDatabaseCount('delivery_record_history', 7);
    $this->assertDatabaseCount('delivery_records', 7);
    $this->assertDatabaseCount('project_control_cells', 4);
    expect(DB::table('delivery_records')->where('status', 'Done')->count())->toBe(4);
    $extra = DB::table('project_risks')->insertGetId($risk);
    $close()->assertSessionHasErrors('close');
    DB::table('project_risks')->where('id', $extra)->update(['status' => 'closed']);
    $close()->assertSessionHasNoErrors();
    expect($project->refresh()->stage)->toBe('Complete');
});
