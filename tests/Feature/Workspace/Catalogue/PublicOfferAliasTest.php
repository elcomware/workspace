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

it('shows only the exact public offer in its published language and removes it when hidden', function () {
    [$org, $actor, $group] = publicAliasFixture('offer-detail-site');
    [$foreign, , $foreignGroup] = publicAliasFixture('offer-detail-other');
    config(['app.public_site_organization' => $org->slug, 'app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $save = app(SaveOfferEntry::class);
    $offer = legacyPublicAlias($org, $group, 'sample_offer', true, false);
    $copy = ['service' => 'technology', 'price' => 125000, 'en' => ['title' => 'Published English', 'summary' => 'Clear scope', 'body' => 'First item', 'before' => 'Prepare'], 'fr' => ['title' => 'Offre publiée', 'summary' => 'Périmètre clair', 'body' => 'Premier élément']];
    $save->handle($org, $actor, $offer, $copy, 'publish');
    $save->handle($org, $actor, $offer, array_replace($copy, ['en' => ['title' => 'Unpublished draft']]), 'draft');
    legacyPublicAlias($foreign, $foreignGroup, 'foreign_only', true, true);
    legacyPublicAlias($org, $group, 'draft_only', true, false);
    legacyPublicAlias($org, $group, 'ambiguous_offer', true, true);
    legacyPublicAlias($org, $group, 'ambiguous-offer', false, false);

    $this->get('/sitemap.xml')->assertOk()->assertSee('https://public.example.test/en/offers/sample-offer/')->assertSee('https://public.example.test/fr/offers/sample-offer/')->assertDontSee('/offers/foreign-only/')->assertDontSee('/offers/draft-only/')->assertDontSee('/offers/ambiguous-offer/');
    $this->get('/en/offers/sample-offer/?campaign=ignored')->assertOk()
        ->assertSee('<link rel="canonical" href="https://public.example.test/en/offers/sample-offer/">', false)
        ->assertSee('<link rel="alternate" hreflang="fr" href="https://public.example.test/fr/offers/sample-offer/">', false)
        ->assertInertia(fn ($page) => $page->component('site/offer')->where('offer.id', 'sample-offer')->where('offer.title', 'Published English')->where('offer.summary', 'Clear scope')->where('offer.body', 'First item')->where('offer.price', 125000)->missing('offer.catalogueId')->missing('offer.draft'));
    $this->get('/fr/offers/sample-offer/')->assertOk()->assertInertia(fn ($page) => $page->where('offer.title', 'Offre publiée')->where('offer.body', 'Premier élément'));
    foreach (['sample_offer', 'foreign-only', 'draft-only', 'ambiguous-offer', 'Sample-offer', 'sample-offer/extra'] as $miss) {
        $this->get('/en/offers/'.$miss.'/')->assertNotFound()->assertSee('<meta name="robots" content="noindex">', false);
    }
    $englishOnly = legacyPublicAlias($org, $group, 'english_only', true, true);
    $englishOnly->forceFill(['published_content' => ['en' => ['title' => 'English only'], 'fr' => ['title' => ''], 'service' => 'technology', 'price' => 0]])->save();
    $this->get('/en/offers/english-only/')->assertOk()->assertDontSee('<link rel="alternate"', false)
        ->assertInertia(fn ($page) => $page->where('offer.price', null));
    $this->get('/fr/offers/english-only/')->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()->assertSee('/en/offers/english-only/')->assertDontSee('/fr/offers/english-only/');
    $this->get('/en/offers/sample-offer/?layout-preview=opaque')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    $save->handle($org, $actor, $offer, $copy, 'hide');
    $this->get('/en/offers/sample-offer/')->assertNotFound()->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('/offers/sample-offer/');
});

it('uses the feed only once and refuses unbound or duplicate records even if an adapter emits them', function () {
    [$org, , $group] = publicAliasFixture('offer-detail-identity');
    config(['app.public_site_organization' => $org->slug]);
    $offer = legacyPublicAlias($org, $group, 'detail_offer', true, true);
    $mock = Mockery::mock(PublishedOffers::class);
    $mock->shouldReceive('entries')->with($org->id)->once()->andReturn([new PublishedEntry('detail-offer', 'offer', '2026-01-01', publicAliasCopy('Unbound'))]);
    $mock->shouldReceive('entries')->with($org->id)->once()->andReturn([
        new PublishedEntry('detail-offer', 'offer', '2026-01-01', publicAliasCopy('Bound'), $offer->id),
        new PublishedEntry('detail-offer', 'offer', '2026-01-01', publicAliasCopy('Duplicate'), $offer->id),
    ]);
    app()->instance(PublishedOffers::class, $mock);
    $this->get('/en/offers/detail-offer')->assertNotFound();
    $this->get('/en/offers/detail-offer')->assertNotFound();
});

it('lists only routable bound offers even if the publication adapter emits invalid or duplicate aliases', function () {
    [$org, , $group] = publicAliasFixture('offer-sitemap-adapter');
    config(['app.public_site_organization' => $org->slug, 'app.url' => 'https://public.example.test']);
    $offer = legacyPublicAlias($org, $group, 'bound', true, true);
    $mock = Mockery::mock(PublishedOffers::class);
    $mock->shouldReceive('entries')->with($org->id)->once()->andReturn([
        new PublishedEntry('duplicate', 'offer', '2026-01-01', publicAliasCopy('One'), $offer->id),
        new PublishedEntry('duplicate', 'offer', '2026-01-01', publicAliasCopy('Two')),
        new PublishedEntry('unbound', 'offer', '2026-01-01', publicAliasCopy('Unbound')),
        new PublishedEntry('unsafe_alias', 'offer', '2026-01-01', publicAliasCopy('Unsafe'), $offer->id),
        new PublishedEntry('123', 'offer', '2026-01-01', publicAliasCopy('Numeric'), $offer->id),
        new PublishedEntry('not-offer', 'article', '2026-01-01', publicAliasCopy('Editorial'), $offer->id),
    ]);
    app()->instance(PublishedOffers::class, $mock);
    $this->get('/sitemap.xml')->assertOk()->assertSee('/en/offers/123/')->assertSee('/fr/offers/123/')
        ->assertDontSee('/offers/duplicate/')->assertDontSee('/offers/unbound/')->assertDontSee('/offers/unsafe_alias/')->assertDontSee('/offers/not-offer/');
});

it('only gives workspace editors routable published locale links for the configured public catalogue', function () {
    [$org, $actor, $group] = publicAliasFixture('offer-links-site');
    [$foreign, $foreignActor, $otherGroup] = publicAliasFixture('offer-links-other');
    config(['app.public_site_organization' => $org->slug, 'inertia.ssr.enabled' => false]);
    $offer = legacyPublicAlias($org, $group, 'real_offer', true, true);
    $englishOnly = legacyPublicAlias($org, $group, 'english_only', true, true);
    $englishOnly->forceFill(['published_content' => ['en' => ['title' => 'English only'], 'fr' => ['title' => ''], 'service' => 'technology', 'price' => 0]])->save();
    $draft = legacyPublicAlias($org, $group, 'draft_only', true, false);
    $collision = legacyPublicAlias($org, $group, 'collision_offer', true, true);
    legacyPublicAlias($org, $group, 'collision-offer', false, false);
    legacyPublicAlias($foreign, $otherGroup, 'private_offer', true, true);

    $this->actingAs(User::query()->findOrFail($actor->user_id))
        ->get("/work/{$org->slug}/catalogue")->assertOk()
        ->assertInertia(fn ($page) => $page->component('catalogue/index')
            ->where("liveOfferUrls.{$offer->id}.en", '/en/offers/real-offer/')
            ->where("liveOfferUrls.{$offer->id}.fr", '/fr/offers/real-offer/')
            ->where("liveOfferUrls.{$englishOnly->id}.en", '/en/offers/english-only/')
            ->missing("liveOfferUrls.{$englishOnly->id}.fr")
            ->missing("liveOfferUrls.{$draft->id}")
            ->missing("liveOfferUrls.{$collision->id}")
            ->where('publicPricingUrls.en', '/en/pricing/'));
    $this->actingAs(User::query()->findOrFail($foreignActor->user_id))
        ->get("/work/{$foreign->slug}/catalogue")->assertOk()
        ->assertInertia(fn ($page) => $page->where('liveOfferUrls', [])->where('publicPricingUrls', []));
});
