<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ProjectIntake;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\Proposal;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('hands Sales proposals to Delivery once at the selected stage', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Sales Studio', 'sales-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $url = '/work/sales-studio/sales';
    $brief = ['name' => 'Lou', 'organisation' => 'Academy', 'preferred' => 'email', 'contact' => 'lou@example.com', 'objective' => 'New identity', 'service' => 'unsure', 'goal' => 'launch', 'timeframe' => 'soon', 'source' => 'Direct', 'owner_id' => $owner->id];
    post($url.'/leads', $brief)->assertRedirect()->assertSessionHasNoErrors();
    $lead = $url.'/leads/e'.Enquiry::query()->sole()->id;
    post($lead.'/stage', ['stage' => 'Won'])->assertRedirect()->assertSessionHasErrors('stage');
    post($lead.'/stage', ['stage' => 'Discovery'])->assertRedirect()->assertSessionHasNoErrors();
    $opp = Opportunity::query()->sole();
    expect($opp->needs)->toBe('New identity');
    $lead = $url.'/leads/o'.$opp->id;
    post($lead.'/proposals', ['title' => 'Academy launch', 'expires_on' => today()->addMonth()->toDateString(), 'share' => true, 'lines' => [['description' => 'Install', 'quantity' => 1, 'unit_price' => 10000]]])->assertRedirect()->assertSessionHasNoErrors();
    $proposal = Proposal::query()->sole();
    $accept = $url.'/proposals/'.$proposal->id.'/accept';
    $payload = ['starts' => today()->toDateString(), 'entry_stage' => 'Deploy'];
    post($accept, $payload)->assertRedirect()->assertSessionHasNoErrors();
    post($accept, $payload)->assertRedirect()->assertSessionHasNoErrors();
    $projects = app(ProjectIntake::class)->byContract($org->id);
    expect($projects)->toHaveCount(1);
    $id = array_values($projects)[0];
    get($url.'?view=proposals')->assertInertia(fn ($page) => $page->where('quotes.0.projectId', (string) $id)->has('quotes.0.entryStages', 3));
    get('/work/sales-studio/delivery?view=control&project='.$id)->assertInertia(fn ($page) => $page->where('accepted.items.0.label', 'Install'));
    get('/work/sales-studio/delivery?project='.$id)->assertInertia(fn ($page) => $page->where('projectId', (string) $id)->has('projects', 1)->where('projects.0.stage', 'Deploy')->has('projects.0.lanes', 5)->has('tasks', 3)->where('projects.0.sprint', 'Sprint 1'));
});
