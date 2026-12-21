<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Catalogue\Actions\AddOfferOutput;
use Modules\Catalogue\Actions\AddOfferPrice;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\CreateServiceGroup;

it('installs all 4 catalogue tables', function () {
    foreach (['service_groups', 'offers', 'offer_prices', 'offer_outputs'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('creates independent offers and rejects overlapping pricing windows', function () {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Catalogue Studio', 'catalogue-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $group = app(CreateServiceGroup::class)->handle($org, $actor, [
        'code' => 'technology',
        'name' => 'Technology & Software',
        'description' => 'Websites, software and digital workspaces',
        'strategy' => 'independent',
    ]);

    $offer = app(CreateOffer::class)->handle($org, $actor, [
        'group_id' => $group->id,
        'code' => 'websites',
        'name' => 'Websites',
        'description' => 'Responsive accessible websites',
        'before_sale' => 'Discovery workshop',
        'after_sale' => '90-day handover support',
        'delivery_kind' => 'project',
    ]);

    $addPrice = app(AddOfferPrice::class);
    $first = $addPrice->handle($org, $actor, $offer, [
        'currency' => 'XOF',
        'amount' => '1500000.0000',
        'effective_from' => '2026-01-01',
        'effective_to' => '2026-06-30',
        'unit' => 'project',
    ]);
    expect($first->amount)->toBe('1500000.0000');

    // Overlapping window rejected
    expect(fn () => $addPrice->handle($org, $actor, $offer, [
        'currency' => 'XOF',
        'amount' => '1600000.0000',
        'effective_from' => '2026-06-01',
        'effective_to' => '2026-12-31',
        'unit' => 'project',
    ]))->toThrow(ValidationException::class);

    // Non-overlapping subsequent window succeeds
    $addPrice->handle($org, $actor, $offer, [
        'currency' => 'XOF',
        'amount' => '1750000.0000',
        'effective_from' => '2026-07-01',
        'effective_to' => null,
        'unit' => 'project',
    ]);

    // Different currency in the same period succeeds
    $addPrice->handle($org, $actor, $offer, [
        'currency' => 'EUR',
        'amount' => '2500.0000',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'unit' => 'project',
    ]);

    $output = app(AddOfferOutput::class)->handle($org, $actor, $offer, [
        'title' => 'Editable website',
        'medium' => 'digital',
        'acceptance' => 'Passes accessibility and mobile review',
    ]);
    expect($output->title)->toBe('Editable website');
});

it('rejects cross-organisation group links and unauthorized catalogue mutations', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $volunteer = User::factory()->create();

    $alpha = app(BootstrapOrganization::class)->handle($alice, 'Alpha Cat', 'alpha-cat', 'XOF');
    $bravo = app(BootstrapOrganization::class)->handle($bob, 'Bravo Cat', 'bravo-cat', 'XOF');

    $bobMember = Membership::query()->where('organization_id', $bravo->id)->firstOrFail();
    $bravoGroup = app(CreateServiceGroup::class)->handle($bravo, $bobMember, [
        'code' => 'bravo_grp',
        'name' => 'Bravo Group',
        'description' => 'Isolated',
        'strategy' => 'independent',
    ]);

    $this->actingAs($alice)
        ->postJson("/work/{$alpha->slug}/catalogue/offers", [
            'group_id' => $bravoGroup->id,
            'code' => 'forged',
            'name' => 'Forged Offer',
            'description' => 'Nope',
            'before_sale' => 'Nope',
            'after_sale' => 'Nope',
            'delivery_kind' => 'project',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('group_id');

    $aliceMember = Membership::query()->where('organization_id', $alpha->id)->firstOrFail();
    $volMember = Membership::create([
        'organization_id' => $alpha->id,
        'user_id' => $volunteer->id,
        'status' => 'active',
    ]);
    $volRole = Role::query()->where('organization_id', $alpha->id)->where('code', 'volunteer')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($alpha, $aliceMember, [
        'member_id' => $volMember->id,
        'role_id' => $volRole->id,
    ]);

    $this->actingAs($volunteer)
        ->post("/work/{$alpha->slug}/catalogue/groups", [
            'code' => 'denied',
            'name' => 'Denied',
            'description' => 'Denied',
            'strategy' => 'independent',
        ])
        ->assertForbidden();
});
