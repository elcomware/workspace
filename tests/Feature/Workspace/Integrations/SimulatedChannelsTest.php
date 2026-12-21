<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Integrations\Models\Integration;
use Modules\Integrations\Models\SyncEvent;

it('enables a channel, runs a test event and disables it again', function () {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Channel Org', 'channel-org');

    $this->actingAs($owner)->post('/work/channel-org/integrations/channels/slack/test')->assertSessionHasErrors('provider');

    $this->actingAs($owner)->post('/work/channel-org/integrations/channels/slack/toggle')->assertRedirect();
    expect(Integration::query()->where('provider', 'slack')->value('status'))->toBe('active');

    $this->actingAs($owner)->post('/work/channel-org/integrations/channels/slack/test')->assertRedirect()->assertSessionHasNoErrors();
    expect(SyncEvent::query()->where('topic', 'simulation.test')->count())->toBe(1);

    $this->actingAs($owner)->get('/work/channel-org/integrations')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('integrations/index')
            ->where('channels.slack.enabled', true)
            ->has('channels.slack.events', 1)
            ->where('channels.hubspot.enabled', false)
            ->has('ecosystem.journeys'));

    $this->actingAs($owner)->post('/work/channel-org/integrations/channels/slack/toggle')->assertRedirect();
    expect(Integration::query()->where('provider', 'slack')->value('status'))->toBe('disabled');
});

it('rejects unknown providers and outsiders', function () {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Guard Org', 'guard-org');

    $this->actingAs($owner)->post('/work/guard-org/integrations/channels/myspace/toggle')->assertNotFound();

    $outsider = User::factory()->create();
    $this->actingAs($outsider)->post('/work/guard-org/integrations/channels/slack/toggle')->assertNotFound();
});
