<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedOffers;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\CreateServiceGroup;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\ServiceGroup;
use Modules\Sales\Models\Enquiry;

/** @return array{Organization, Membership, ServiceGroup} */
function publicAliasFixture(string $slug): array
{
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Synthetic catalogue', $slug);
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $group = app(CreateServiceGroup::class)->handle($org, $actor, [
        'code' => 'technology', 'name' => 'Technology', 'description' => '', 'strategy' => 'independent',
    ]);

    return [$org, $actor, $group];
}

/** @return array<string,mixed> */
function publicAliasCopy(string $name): array
{
    return ['service' => 'technology', 'price' => 0, 'en' => ['title' => $name], 'fr' => ['title' => $name]];
}

/** A legacy persisted row bypasses the now stricter creation action. */
function legacyPublicAlias(Organization $org, ServiceGroup $group, string $code, bool $active, bool $published): Offer
{
    $offer = Offer::query()->create([
        'organization_id' => $org->id, 'group_id' => $group->id, 'code' => $code, 'name' => $code,
        'description' => 'Synthetic offer', 'before_sale' => '', 'after_sale' => '', 'delivery_kind' => 'service',
        'active' => $active,
    ]);
    $offer->forceFill(['published_content' => $published ? publicAliasCopy($code) : null])->save();

    return $offer;
}

it('never exposes a legacy alias collision after changing either offer visibility in either insertion order', function () {
    [$org, $actor, $group] = publicAliasFixture('main-alias-site');
    [$foreign, , $otherGroup] = publicAliasFixture('other-alias-site');
    config(['app.public_site_organization' => $org->slug]);
    $single = legacyPublicAlias($org, $group, 'safe_offer', true, true);
    $foreignSingle = legacyPublicAlias($foreign, $otherGroup, 'safe-offer', true, true);
    $foreignAmbiguousHere = legacyPublicAlias($foreign, $otherGroup, 'first-alias', true, true);
    $provider = app(PublishedOffers::class);
    $save = app(SaveOfferEntry::class);

    foreach ([['first_alias', 'first-alias'], ['second-alias', 'second_alias']] as $i => [$a, $b]) {
        $first = legacyPublicAlias($org, $group, $a, true, true);
        $second = legacyPublicAlias($org, $group, $b, false, false);
        $alias = str_replace('_', '-', $a);
        foreach ([[$first, 'publish'], [$second, 'publish'], [$first, 'hide'], [$first, 'publish'], [$second, 'hide']] as $j => [$candidate, $state]) {
            $save->handle($org, $actor, $candidate, publicAliasCopy($candidate->name), $state);
            expect(array_map(static fn (PublishedEntry $e): string => $e->id, $provider->entries($org->id)))
                ->toBe(['safe-offer']);

            $email = "alias-$i-$j@example.org";
            $this->postJson('/en/contact', [
                'name' => 'Synthetic client', 'contact' => $email, 'objective' => 'Synthetic public request',
                'offerIds' => [$alias, 'safe-offer'],
            ])->assertCreated();
            $saved = Enquiry::query()->where('organization_id', $org->id)->where('email', $email)->sole();
            expect($saved->brief['offers'])->toBe([$single->id])
                ->not->toContain($first->id, $second->id, $foreignSingle->id);
        }
        expect($first->refresh()->code)->toBe($a)->and($second->refresh()->code)->toBe($b);
    }
    expect(array_map(static fn (PublishedEntry $e): ?int => $e->catalogueId(), $provider->entries($foreign->id)))
        ->toBe([$foreignSingle->id, $foreignAmbiguousHere->id]);

    $this->getJson('/api/public')->assertOk()->assertJsonPath('entries.0.id', 'safe-offer')
        ->assertJsonMissingPath('entries.0.catalogueId')->assertJsonCount(1, 'entries');
});

it('reserves canonical aliases in explicit and generated offer creation while leaving old rows untouched', function () {
    [$org, $actor, $group] = publicAliasFixture('new-alias-site');
    [$foreign, $foreignActor, $otherGroup] = publicAliasFixture('new-other-alias-site');
    $source = legacyPublicAlias($org, $group, 'reserved-path', false, false);
    $create = app(CreateOffer::class);
    $input = [
        'group_id' => $group->id, 'code' => 'reserved_path', 'name' => 'Not another public identity',
        'description' => '', 'before_sale' => '', 'after_sale' => '', 'delivery_kind' => 'service',
    ];
    expect(fn () => $create->handle($org, $actor, $input))->toThrow(ValidationException::class);
    $suffix = app(SaveOfferEntry::class)->handle($org, $actor, null, publicAliasCopy('Reserved Path'), 'draft');
    expect($suffix->code)->toBe('reserved_path_2')->and($source->refresh()->code)->toBe('reserved-path');

    $other = $create->handle($foreign, $foreignActor, array_replace($input, ['group_id' => $otherGroup->id]));
    expect($other->code)->toBe('reserved_path');
});

it('binds intake to the exact published identity and fails closed if an adapter ever emits two', function () {
    [$org, , $group] = publicAliasFixture('intake-id-site');
    config(['app.public_site_organization' => $org->slug]);
    $public = legacyPublicAlias($org, $group, 'example_offer', true, true);
    $hidden = legacyPublicAlias($org, $group, 'example-offer', true, false);

    // Test the consumer independently of the Catalogue provider's alias quarantine.
    $mock = Mockery::mock(PublishedOffers::class);
    $mock->shouldReceive('entries')->with($org->id)->once()->andReturn([
        new PublishedEntry('example-offer', 'offer', '2026-01-01', publicAliasCopy('Published'), $public->id),
    ]);
    $mock->shouldReceive('entries')->with($org->id)->once()->andReturn([
        new PublishedEntry('example-offer', 'offer', '2026-01-01', publicAliasCopy('Typo or stale provider row'), $hidden->id),
        new PublishedEntry('example-offer', 'offer', '2026-01-01', publicAliasCopy('Published'), $public->id),
    ]);
    app()->instance(PublishedOffers::class, $mock);
    foreach (['single@example.org' => [$public->id], 'ambiguous@example.org' => []] as $email => $ids) {
        $this->postJson('/fr/contact', [
            'name' => 'Synthetic client', 'contact' => $email, 'objective' => 'Synthetic public request',
            'offerIds' => ['example-offer'],
        ])->assertCreated();
        $saved = Enquiry::query()->where('organization_id', $org->id)->where('email', $email)->sole();
        expect($saved->brief['offers'])->toBe($ids)->not->toContain($hidden->id);
    }
});
