<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Services\PortfolioData;
use Modules\Delivery\Services\RegisterData;

it('finds old-page delivery records without exposing detail or superseded gate items', function (): void {
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $project = DB::table('projects')->where('organization_id', $org->id)->orderByDesc('id')->first();
    expect($project)->not->toBeNull();
    $column = DB::table('board_columns')->insertGetId(['organization_id' => $org->id, 'project_id' => $project->id, 'name' => 'Finder fixture', 'position' => 999]);
    $task = DB::table('tasks')->insertGetId(['organization_id' => $org->id, 'project_id' => $project->id, 'column_id' => $column, 'title' => 'Finder task 100%_exact', 'description' => 'Never returned', 'priority' => 2, 'position' => 1]);
    $record = DB::table('delivery_records')->insertGetId(['project_id' => $project->id, 'kind' => 'Risk', 'title' => 'Finder risk', 'summary' => 'Never returned', 'status' => 'Open', 'revision' => 1, 'data' => '{}']);
    $day = today()->toDateString();
    $phase = DB::table('project_phases')->insertGetId(['organization_id' => $org->id, 'project_id' => $project->id, 'position' => 999, 'name' => 'Finder phase', 'starts' => $day]);
    $gate = ['organization_id' => $org->id, 'project_id' => $project->id, 'phase_id' => $phase, 'name' => 'Finder phase', 'starts' => $day, 'ends' => $day, 'position' => 999, 'checks' => '[]', 'author_id' => $member->id];
    DB::table('phase_gates')->insert($gate + ['revision' => 1, 'items' => json_encode([['title' => 'Superseded finder item']], JSON_THROW_ON_ERROR)]);
    DB::table('phase_gates')->insert($gate + ['revision' => 2, 'items' => json_encode([['title' => 'Other entry'], ['title' => 'Current finder item', 'description' => 'Never returned']], JSON_THROW_ON_ERROR)]);
    $url = '/work/'.$org->slug.'/delivery/record-finder';
    $this->getJson($url.'?q=finder')->assertUnauthorized();
    $member->user->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($member->user);
    $this->getJson($url)->assertOk()->assertExactJson(['items' => [], 'more' => false]);
    $this->getJson($url.'?q[]=finder')->assertUnprocessable();
    $response = $this->getJson($url.'?q=finder')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(4, 'items');
    $paths = array_column($response->json('items'), 'href');
    $base = '/work/'.$org->slug.'/delivery?project='.$project->id;
    expect($paths)->toContain($base.'&tab=work&layout=list&task='.$task)
        ->toContain($base.'&tab=registers&kind=Risk&record='.$record)
        ->toContain($base.'&tab=gates&phase='.$phase)
        ->toContain($base.'&tab=gates&phase='.$phase.'&deliverable=2');
    expect($response->getContent())->not->toContain('Never returned')->not->toContain('Superseded finder item');
    $this->getJson($url.'?q='.rawurlencode('%_exact'))->assertOk()->assertJsonCount(1, 'items');
    $member->user->forceFill(['locale' => 'fr-FR'])->save();
    $this->getJson($url.'?q='.rawurlencode($project->code.' Risque'))->assertOk()
        ->assertJsonFragment(['href' => $base.'&tab=registers&kind=Risk&record='.$record]);
    $unicode = DB::table('tasks')->insertGetId(['organization_id' => $org->id, 'project_id' => $project->id, 'column_id' => $column, 'title' => 'مراجعة الملف', 'priority' => 2, 'position' => 2]);
    $this->getJson($url.'?q='.rawurlencode('مراجعة الملف'))->assertOk()
        ->assertJsonFragment(['href' => $base.'&tab=work&layout=list&task='.$unicode]);
    $this->getJson($url.'?q='.rawurlencode('☃☃'))->assertOk()->assertExactJson(['items' => [], 'more' => false]);
    $processes = RegisterData::processes();
    $process = array_key_first($processes);
    expect($process)->not->toBeNull();
    $this->getJson($url.'?q='.rawurlencode($project->code.' process '.$process))->assertOk()
        ->assertJsonFragment(['href' => $base.'&tab=matrix&process='.$process]);
    foreach (range(10, 40) as $i) {
        DB::table('tasks')->insert(['organization_id' => $org->id, 'project_id' => $project->id, 'column_id' => $column, 'title' => 'Bounded finder '.$i, 'priority' => 2, 'position' => $i]);
    }
    $first = $this->getJson($url.'?q=bounded')->assertOk()->assertJsonCount(25, 'items')->assertJsonPath('more', true);
    $this->getJson($url.'?q=bounded')->assertExactJson($first->json());
    $foreign = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Foreign finder', 'foreign-finder');
    $foreignMember = Membership::where('organization_id', $foreign->id)->firstOrFail();
    $account = DB::table('accounts')->insertGetId(['organization_id' => $foreign->id, 'name' => 'Foreign account', 'kind' => 'client', 'status' => 'active']);
    $foreignProject = DB::table('projects')->insertGetId(['organization_id' => $foreign->id, 'account_id' => $account, 'manager_id' => $foreignMember->id, 'code' => 'OTHER-FINDER', 'name' => 'Foreign project', 'status' => 'Active', 'starts' => $day, 'currency' => 'XOF']);
    $foreignColumn = DB::table('board_columns')->insertGetId(['organization_id' => $foreign->id, 'project_id' => $foreignProject, 'name' => 'Queued', 'position' => 0]);
    DB::table('tasks')->insert(['organization_id' => $foreign->id, 'project_id' => $foreignProject, 'column_id' => $foreignColumn, 'title' => 'Private foreign needle', 'priority' => 2, 'position' => 1]);
    $this->getJson('/work/'.$foreign->slug.'/delivery/record-finder?q=bounded')->assertNotFound();
    $this->getJson($url.'?q=Private%20foreign%20needle')->assertOk()->assertExactJson(['items' => [], 'more' => false]);
    $foreignMember->user->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($foreignMember->user)->getJson('/work/'.$foreign->slug.'/delivery/record-finder?q=Private%20foreign%20needle')->assertOk()->assertJsonCount(1, 'items');
    $visible = (int) DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->value('id');
    $portfolio = app(PortfolioData::class)->forOrganization($org, null, [(string) $visible], includeOutsidePage: false);
    expect($portfolio['otherProjects'])->toBe([])
        ->and($portfolio['performance'])->toHaveKey($visible)
        ->and($portfolio['performance'])->not->toHaveKey($project->id);
});
