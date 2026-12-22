<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\NullCampaignAttribution;
use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Marketing\Actions\CreateCampaign;
use Modules\Sales\Actions\CaptureEnquiry;

it('shows actual campaign counts, an authoritative zero, and unavailable Sales separately', function () {
    $owner = User::factory()->create();
    $foreignOwner = User::factory()->create();
    $provisioning = app(OrganizationProvisioning::class);
    $org = $provisioning->bootstrap($owner, 'Synthetic marketing', 'marketing-results');
    $foreign = $provisioning->bootstrap($foreignOwner, 'Other tenant', 'foreign-marketing-results');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $foreignActor = Membership::query()->where('organization_id', $foreign->id)->firstOrFail();
    $create = app(CreateCampaign::class);
    $attributes = ['name' => 'Synthetic programme', 'channel' => 'web', 'budget' => '0', 'currency' => 'XOF', 'ends' => null];
    $campaign = $create->handle($org, $actor, $attributes + ['owner_id' => $actor->id, 'starts' => '2026-06-02']);
    $empty = $create->handle($org, $actor, $attributes + ['owner_id' => $actor->id, 'starts' => '2026-06-01']);
    $foreignCampaign = $create->handle($foreign, $foreignActor, $attributes + ['owner_id' => $foreignActor->id, 'starts' => '2026-06-02']);

    $capture = app(CaptureEnquiry::class);
    $entry = ['site_id' => null, 'contact_id' => null, 'sender' => 'Fictional visitor', 'needs' => 'Test an enquiry workflow.', 'answers' => []];
    $enquiry = $capture->handle($org, null, $entry + ['email' => 'one@example.org', 'campaign_id' => $campaign->id]);
    $capture->handle($org, null, $entry + ['email' => 'two@example.org', 'campaign_id' => $campaign->id]);
    $capture->handle($org, null, $entry + ['email' => 'direct@example.org', 'campaign_id' => null]);
    $capture->handle($foreign, null, $entry + ['email' => 'other@example.org', 'campaign_id' => $foreignCampaign->id]);

    $this->actingAs($owner)->post("/work/{$org->slug}/sales/enquiries/{$enquiry->id}/convert", [
        'account_name' => 'Fictional account',
        'title' => 'Synthetic opportunity',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $url = "/work/{$org->slug}/marketing";
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('marketing/index')
        ->where('attributionAvailable', true)
        ->has('campaigns', 2)
        ->where('campaigns.0.id', $campaign->id)
        ->where('campaigns.0.enquiries_count', 2)
        ->where('campaigns.0.converted_count', 1)
        ->where('campaigns.1.id', $empty->id)
        ->where('campaigns.1.enquiries_count', 0)
        ->where('campaigns.1.converted_count', 0)
        ->where('stats.attributed_enquiries', 2)
        ->where('stats.total_enquiries', 3)
        ->where('stats.converted_opportunities', 1));

    $this->app->instance(CampaignAttribution::class, new NullCampaignAttribution);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('attributionAvailable', false)
        ->where('campaigns.0.enquiries_count', null)
        ->where('campaigns.0.converted_count', null)
        ->where('campaigns.1.enquiries_count', null)
        ->where('stats.attributed_enquiries', null)
        ->where('stats.total_enquiries', null)
        ->where('stats.converted_opportunities', null));
});
