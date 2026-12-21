<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Integrations\Models\SyncEvent;

it('filters and searches sync events server-side and renders ecosystem contracts', function () {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Sync Org', 'sync-org');

    $this->actingAs($owner)->post('/work/sync-org/integrations/channels/slack/toggle')->assertRedirect();
    $this->actingAs($owner)->post('/work/sync-org/integrations/channels/slack/test')->assertRedirect();
    $this->actingAs($owner)->post('/work/sync-org/integrations/channels/hubspot/toggle')->assertRedirect();
    $this->actingAs($owner)->post('/work/sync-org/integrations/channels/hubspot/test')->assertRedirect();

    expect(SyncEvent::query()->count())->toBe(2);

    $this->actingAs($owner)
        ->get('/work/sync-org/integrations?view=log&filters[provider][]=slack&search=simulation')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('integrations/index')
            ->where('syncLogTable.serverState.total', 1)
            ->where('syncLogTable.rows.0.provider', 'slack'));

    $this->actingAs($owner)
        ->get('/work/sync-org/integrations?view=ecosystem')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('integrations/index')
            ->has('ecosystem.published')
            ->has('ecosystem.sharedProjects')
            ->has('ecosystem.journeys'));
});
