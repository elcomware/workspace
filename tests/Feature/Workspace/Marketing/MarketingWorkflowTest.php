<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Marketing\Actions\CreateCampaign;
use Modules\Sales\Actions\CaptureEnquiry;

it('installs the marketing campaigns table', function () {
    expect(Schema::hasTable('campaigns'))->toBeTrue();
});

it('creates campaigns, validates dates and owner scope, and attributes enquiries', function () {
    $ownerUser = User::factory()->create();
    $otherUser = User::factory()->create();
    $orgA = app(BootstrapOrganization::class)->handle($ownerUser, 'Alpha Studio', 'alpha-mkt', 'XOF');
    $orgB = app(BootstrapOrganization::class)->handle($otherUser, 'Beta Studio', 'beta-mkt', 'XOF');

    $actorA = Membership::query()->where('organization_id', $orgA->id)->firstOrFail();
    $actorB = Membership::query()->where('organization_id', $orgB->id)->firstOrFail();

    $createCampaign = app(CreateCampaign::class);

    // Rejects end date before start date
    expect(fn () => $createCampaign->handle($orgA, $actorA, [
        'name' => 'Invalid Window',
        'channel' => 'web',
        'owner_id' => $actorA->id,
        'budget' => '1000',
        'currency' => 'XOF',
        'starts' => '2026-06-01',
        'ends' => '2026-05-01',
    ]))->toThrow(ValidationException::class);

    // Rejects cross-org owner
    expect(fn () => $createCampaign->handle($orgA, $actorA, [
        'name' => 'Cross Org Owner',
        'channel' => 'web',
        'owner_id' => $actorB->id,
        'budget' => '1000',
        'currency' => 'XOF',
        'starts' => '2026-01-01',
        'ends' => '2026-12-31',
    ]))->toThrow(ValidationException::class);

    $campaign = $createCampaign->handle($orgA, $actorA, [
        'name' => 'Q1 Outreach',
        'channel' => 'web',
        'owner_id' => $actorA->id,
        'budget' => '250000.0000',
        'currency' => 'XOF',
        'starts' => '2026-01-01',
        'ends' => '2026-03-31',
    ]);

    app(CaptureEnquiry::class)->handle($orgA, null, [
        'site_id' => null,
        'contact_id' => null,
        'campaign_id' => $campaign->id,
        'sender' => 'Example Coop',
        'email' => 'hello@example.org',
        'needs' => 'Need a new reporting workspace.',
        'answers' => [],
    ]);

    $this->actingAs($ownerUser)
        ->get("/work/{$orgA->slug}/marketing")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('marketing/index')
            ->where('stats.attributed_enquiries', 1)
            ->where('campaigns.0.enquiries_count', 1)
        );

    // Cross-org member is blocked
    $this->actingAs($otherUser)
        ->get("/work/{$orgA->slug}/marketing")
        ->assertNotFound();
});

it('requires marketing.manage permission to create campaigns via HTTP', function () {
    $founder = User::factory()->create();
    $viewer = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'RBAC Marketing', 'rbac-mkt', 'XOF');
    $founderMember = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $viewerMember = Membership::create([
        'organization_id' => $org->id,
        'user_id' => $viewer->id,
        'status' => 'active',
    ]);

    $memberRole = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $founderMember, [
        'member_id' => $viewerMember->id,
        'role_id' => $memberRole->id,
        'starts' => now()->subMinute()->toDateTimeString(),
    ]);

    $this->actingAs($viewer)
        ->post("/work/{$org->slug}/marketing/campaigns", [
            'name' => 'Unauthorized',
            'channel' => 'web',
            'owner_id' => $viewerMember->id,
            'budget' => '100',
            'currency' => 'XOF',
            'starts' => '2026-01-01',
        ])
        ->assertForbidden();
});
