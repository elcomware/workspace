<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Integrations\Actions\RegisterIntegration;

it('keeps credential references out of the integration desk even for an owner', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Private Org', 'private-org');
    app(RegisterIntegration::class)->handle($org, $org->memberships()->sole(), 'slack', 'Configured reference', 'vault://private/synthetic-reference');
    $this->actingAs($owner)->get('/work/private-org/integrations')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('integrations', 1)->missing('integrations.0.secret_reference'))
        ->assertDontSee('vault://private/synthetic-reference');
    Http::assertNothingSent();
});
