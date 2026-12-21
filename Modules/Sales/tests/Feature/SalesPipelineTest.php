<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\Proposal;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('keeps the brief through discovery, draft, sharing and decline', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Sales Studio', 'sales-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $url = '/work/sales-studio/sales';
    $brief = ['name' => 'Lou', 'organisation' => 'Academy', 'preferred' => 'email', 'contact' => 'lou@example.com', 'objective' => 'New identity', 'service' => 'identity', 'goal' => 'launch', 'timeframe' => 'soon', 'source' => 'Direct', 'owner_id' => $owner->id];
    post($url.'/leads', $brief)->assertRedirect()->assertSessionHasNoErrors();
    $lead = $url.'/leads/e'.Enquiry::query()->sole()->id;
    post($lead.'/stage', ['stage' => 'Won'])->assertRedirect()->assertSessionHasErrors('stage');
    post($lead.'/stage', ['stage' => 'Discovery'])->assertRedirect()->assertSessionHasNoErrors();
    $opp = Opportunity::query()->sole();
    expect($opp->needs)->toBe('New identity');
    $lead = $url.'/leads/o'.$opp->id;
    post($lead.'/activities', ['kind' => 'Note', 'note' => 'Confirmed'])->assertRedirect()->assertSessionHasNoErrors();
    post($lead.'/next-step', ['owner_id' => $owner->id, 'stage' => 'Discovery', 'next_action' => 'Review', 'follow_up' => '2027-01-05'])->assertRedirect()->assertSessionHasNoErrors();
    post($lead.'/proposals', ['title' => 'Brand', 'expires_on' => '2027-01-21', 'share' => false, 'lines' => [['description' => 'Design', 'quantity' => 1, 'unit_price' => 10000]]])->assertRedirect()->assertSessionHasNoErrors();
    $proposal = Proposal::query()->sole();
    expect($proposal->status)->toBe('draft');
    $target = $url.'/proposals/'.$proposal->id;
    post($target.'/share')->assertRedirect()->assertSessionHasNoErrors();
    expect($proposal->refresh()->status)->toBe('sent');
    post($target.'/decline', ['reason' => 'Later'])->assertRedirect()->assertSessionHasNoErrors();
    expect($proposal->refresh()->status)->toBe('rejected');
});
