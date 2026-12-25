<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sales\Models\Activity;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\FollowUp;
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

it('closes a new enquiry with a reason, preserves history and clears active follow-up', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Close Studio', 'close-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $url = '/work/close-studio/sales';
    post($url.'/leads', ['name' => 'Lou', 'organisation' => 'Academy', 'preferred' => 'email', 'contact' => 'lou@example.com', 'objective' => 'New identity', 'service' => 'identity', 'goal' => 'launch', 'timeframe' => 'soon', 'source' => 'Direct', 'owner_id' => $owner->id])->assertSessionHasNoErrors();
    $enquiry = Enquiry::query()->sole();
    $lead = $url.'/leads/e'.$enquiry->id;
    post($lead.'/next-step', ['owner_id' => $owner->id, 'stage' => 'New', 'next_action' => 'Review', 'follow_up' => '2027-01-05'])->assertSessionHasNoErrors();
    post($lead.'/stage', ['stage' => 'Lost'])->assertSessionHasErrors('stage');
    post($lead.'/close', ['reason' => 'invalid'])->assertSessionHasErrors('reason');
    expect($enquiry->refresh()->status)->toBe('new');
    post($lead.'/close', ['reason' => 'not_fit', 'note' => 'Outside our service area'])->assertSessionHasNoErrors();
    expect($enquiry->refresh()->status)->toBe('lost')
        ->and($enquiry->follow_up_on)->toBeNull()
        ->and($enquiry->next_action)->toBeNull();
    $activity = Activity::query()->where('enquiry_id', $enquiry->id)->where('kind', 'Closure')->sole();
    expect($activity->body)->toContain('Outside our service area');
    post($lead.'/close', ['reason' => 'client_declined'])->assertSessionHasErrors('stage');
    post($lead.'/stage', ['stage' => 'New'])->assertSessionHasNoErrors();
    expect($enquiry->refresh()->status)->toBe('new');
    expect($activity->fresh())->not->toBeNull();
});

it('closes an opportunity after discovery without changing any shared proposal and retires follow-up', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Opportunity Studio', 'opportunity-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $url = '/work/opportunity-studio/sales';
    post($url.'/leads', ['name' => 'Lou', 'organisation' => 'Academy', 'preferred' => 'email', 'contact' => 'lou@example.com', 'objective' => 'New identity', 'service' => 'identity', 'goal' => 'launch', 'timeframe' => 'soon', 'source' => 'Direct', 'owner_id' => $owner->id])->assertSessionHasNoErrors();
    post($url.'/leads/e'.Enquiry::query()->sole()->id.'/stage', ['stage' => 'Discovery'])->assertSessionHasNoErrors();
    $opp = Opportunity::query()->sole();
    $lead = $url.'/leads/o'.$opp->id;
    post($lead.'/proposals', ['title' => 'Brand', 'expires_on' => '2027-01-21', 'share' => false, 'lines' => [['description' => 'Design', 'quantity' => 1, 'unit_price' => 10000]]])->assertSessionHasNoErrors();
    $proposal = Proposal::query()->sole();
    post($url.'/proposals/'.$proposal->id.'/share')->assertSessionHasNoErrors();
    expect(FollowUp::query()->where('opportunity_id', $opp->id)->whereNull('completed_at')->count())->toBeGreaterThan(0);
    post($lead.'/close', ['reason' => 'client_declined', 'note' => 'No longer required'])->assertSessionHasNoErrors();
    expect($opp->refresh()->stage->name)->toBe('Lost')
        ->and($proposal->refresh()->status)->toBe('sent')
        ->and(FollowUp::query()->where('opportunity_id', $opp->id)->whereNull('completed_at')->count())->toBe(0);
    expect(Activity::query()->where('opportunity_id', $opp->id)->where('kind', 'Closure')->sole()->body)->toContain('No longer required');
    post($url.'/proposals/'.$proposal->id.'/decline', ['reason' => 'Later response'])->assertSessionHasNoErrors();
    expect($opp->refresh()->stage->name)->toBe('Lost')
        ->and($proposal->refresh()->status)->toBe('rejected')
        ->and(FollowUp::query()->where('opportunity_id', $opp->id)->whereNull('completed_at')->count())->toBe(0);

});

it('refuses closure across organisation boundaries', function () {
    $user = User::factory()->create();
    $foreign = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Private Studio', 'private-studio');
    app(OrganizationProvisioning::class)->bootstrap($foreign, 'Foreign Studio', 'foreign-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    post('/work/private-studio/sales/leads', ['name' => 'Lou', 'organisation' => 'Academy', 'preferred' => 'email', 'contact' => 'lou@example.com', 'objective' => 'New identity', 'service' => 'identity', 'goal' => 'launch', 'timeframe' => 'soon', 'source' => 'Direct', 'owner_id' => $owner->id])->assertSessionHasNoErrors();
    $enquiry = Enquiry::query()->sole();
    actingAs($foreign);
    post('/work/foreign-studio/sales/leads/e'.$enquiry->id.'/close', ['reason' => 'not_fit'])->assertNotFound();
    expect($enquiry->refresh()->status)->toBe('new');
});
