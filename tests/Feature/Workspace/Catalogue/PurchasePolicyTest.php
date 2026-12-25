<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Commerce\DigitalReleaseChoices;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Actions\ToggleOfferStatus;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;
use Tests\Support\Commerce\DigitalOrderFixture;

/** @return array{Organization,Membership,Offer,array<string,mixed>} */
function commercePolicyFixture(string $slug): array
{
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Synthetic commerce', $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $content = ['service' => 'technology', 'price' => 1000, 'en' => ['title' => 'Synthetic package'], 'fr' => ['title' => 'Forfait test']];
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, $content, 'publish');
    $seller = app(LegalEntities::class)->primary($org->id);
    $terms = ['mode' => 'fixed_request', 'fulfilment' => 'service', 'seller_id' => $seller?->id, 'currency' => 'XOF',
        'minor_units' => 0, 'net' => '1000', 'tax_rate' => '18.125', 'tax_policy' => 'Synthetic test only', 'terms_version' => 'test-v1',
        'terms_en' => 'Test terms', 'terms_fr' => 'Conditions test', 'scope_en' => 'Test scope', 'scope_fr' => 'Périmètre test',
        'effective_from' => '2026-01-01', 'effective_to' => '2026-12-31'];

    return [$org, $actor, $offer, $terms];
}

it('defaults existing offers to enquiry without treating missing price as free', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-default');
    expect(Schema::hasTable('offer_purchase_policies'))->toBeTrue()
        ->and(app(PurchasableOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', '2026-06-01'))->toBeNull();
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [...$terms, 'net' => null], null);
    expect(fn () => app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    $zero = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [...$terms, 'net' => '0'], $draft->id);
    $approved = app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $zero->id);
    $snapshot = app(PurchasableOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', '2026-06-01');
    expect($snapshot?->id)->toBe($approved->id)->and($snapshot?->total)->toBe('0.0000');
});

it('pins exact reviewed terms and publication, never extrapolates expired or foreign policy', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-pinned');
    [$other] = commercePolicyFixture('commerce-foreign');
    $read = app(PurchasableOffers::class);
    $save = app(SavePurchasePolicyDraft::class);
    $publish = app(PublishPurchasePolicy::class);
    $code = str_replace('_', '-', $offer->code);
    $draft = $save->handle($org, $actor, $offer, $terms, null);
    expect($read->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull();
    $approved = $publish->handle($org, $actor, $offer, $draft->id);
    expect($publish->handle($org, $actor, $offer, $draft->id)->id)->toBe($approved->id);
    $s = $read->find($org->id, $code, 'XOF', '2026-06-01');
    expect($s?->net)->toBe('1000.0000')->and($s?->tax)->toBe('181.0000')->and($s?->total)->toBe('1181.0000')
        ->and($s?->titleFr)->toBe('Forfait test')
        ->and($read->find($org->id, $code, 'EUR', '2026-06-01'))->toBeNull()
        ->and($read->find($org->id, $code, 'XOF', '2027-01-01'))->toBeNull()
        ->and($read->find($other->id, $code, 'XOF', '2026-06-01'))->toBeNull();
    $new = $save->handle($org, $actor, $offer, [...$terms, 'net' => '2000'], $approved->id);
    expect($read->find($org->id, $code, 'XOF', '2026-06-01')?->id)->toBe($approved->id);
    expect(fn () => $save->handle($org, $actor, $offer, $terms, $approved->id))->toThrow(ValidationException::class);
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    expect($read->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull();
    expect(fn () => $publish->handle($org, $actor, $offer, $new->id))->toThrow(ValidationException::class);
    expect(OfferPurchasePolicy::query()->findOrFail($approved->id)->terms['total'])->toBe('1181.0000');
});

it('rejects digital approval until private pinned entitlement and settlement exist, and blocks foreign actors and assets', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-digital');
    [$foreign, $foreignActor] = commercePolicyFixture('commerce-digital-other');
    $save = app(SavePurchasePolicyDraft::class);
    $publish = app(PublishPurchasePolicy::class);
    expect(fn () => $save->handle($org, $foreignActor, $offer, $terms, null))->toThrow(AuthorizationException::class);
    expect(fn () => $save->handle($org, $actor, $offer, [...$terms, 'seller_id' => app(LegalEntities::class)->primary($foreign->id)?->id], null))->toThrow(ValidationException::class);
    expect(fn () => $save->handle($org, $actor, $offer, [...$terms, 'mode' => 'digital', 'fulfilment' => 'template', 'asset_id' => 999999, 'asset_version_id' => 999999], null))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, [...$terms, 'mode' => 'digital', 'fulfilment' => 'premium', 'feature_key' => 'test.feature', 'duration_days' => 30], null);
    expect(fn () => $publish->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    expect(app(PurchasableOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', '2026-06-01'))->toBeNull();
});

it('revokes eligibility when an approved offer is hidden even if reactivated', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-hidden');
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, $terms, null);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $code = str_replace('_', '-', $offer->code);
    $toggle = app(ToggleOfferStatus::class);
    $toggle->handle($org, $actor, $offer);
    expect(app(PurchasableOffers::class)->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull();
    $toggle->handle($org, $actor, $offer);
    expect(app(PurchasableOffers::class)->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull();
});

it('exposes policy editing only to authorized tenant staff and keeps public website as enquiry', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-route');
    [$foreign, $foreignActor] = commercePolicyFixture('commerce-route-other');
    $path = "/work/{$org->slug}/catalogue/offers/{$offer->id}/purchase-policy";
    $this->actingAs($foreignActor->user)->getJson($path)->assertNotFound();
    $this->withoutVite();
    $this->actingAs($actor->user)->get($path)->assertOk();
    $this->actingAs($actor->user)->post($path, ['terms' => $terms])->assertRedirect();
    $draft = OfferPurchasePolicy::query()->where('organization_id', $org->id)->where('status', 'draft')->sole();
    $this->actingAs($actor->user)->post($path.'/approve', ['revision' => $draft->id])->assertRedirect();
    expect(OfferPurchasePolicy::query()->where('status', 'approved')->count())->toBe(1);
    config(['app.public_site_organization' => $org->slug]);
    $this->getJson('/api/public')->assertOk()->assertJsonMissingPath('entries.0.terms');
});

it('derives currency precision from the legal entity and rejects mismatches', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-precision');
    $save = app(SavePurchasePolicyDraft::class);
    expect(fn () => $save->handle($org, $actor, $offer, [...$terms, 'minor_units' => 2], null))->toThrow(ValidationException::class);
    expect(fn () => $save->handle($org, $actor, $offer, [...$terms, 'currency' => 'EUR'], null))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, [...$terms, 'currency' => null, 'minor_units' => null], null);
    expect($draft->terms['currency'])->toBe('XOF')->and($draft->terms['minor_units'])->toBe(0);
    expect(PurchasePolicyTerms::currencyScale('EUR'))->toBe(2)
        ->and(PurchasePolicyTerms::currencyScale('KWD'))->toBe(3)
        ->and(PurchasePolicyTerms::currencyScale('ZZZ'))->toBeNull();
});

it('prepares a positive digital purchase against a checked exact release without authorizing checkout', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-prepared');
    $release = new DigitalRelease(72, $org->id, 18, 22, 2, str_repeat('a', 64), 2048, 'application/pdf', 'Second edition');
    $directory = Mockery::mock(EligibleDigitalReleases::class);
    $directory->shouldReceive('find')->with($org->id, 72)->andReturn($release, $release, $release, null);
    app()->instance(EligibleDigitalReleases::class, $directory);
    $choices = Mockery::mock(DigitalReleaseChoices::class);
    $choices->shouldReceive('canSelect')->withArgs(fn ($user, $organization, $id) => $user->id === $actor->user_id && $organization->id === $org->id && $id === 72)->andReturn(true);
    app()->instance(DigitalReleaseChoices::class, $choices);
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [...$terms, 'mode' => 'digital', 'fulfilment' => 'template', 'access_window' => 'non_expiring', 'release_id' => 72], null);
    $approved = app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $code = str_replace('_', '-', $offer->code);
    $read = app(PreparedDigitalOffers::class);
    $prepared = $read->find($org->id, $code, 'XOF', '2026-06-01');
    expect($prepared?->purchase->id)->toBe($approved->id)
        ->and($prepared?->purchase->total)->toBe('1181.0000')
        ->and($prepared?->release?->versionId)->toBe(18)
        ->and($prepared?->release?->sha256)->toBe(str_repeat('a', 64))
        ->and(app(PurchasableOffers::class)->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull()
        ->and(app(PurchasableOffers::class)->options($org->id, '', '2026-06-01'))->toBe([])
        ->and($read->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull();
});

it('requires a strictly positive digital total and refuses unknown or mismatched capability versions', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-capability');
    $kind = FulfilmentKind::Premium;
    $capability = new DigitalCapability($kind, 'synthetic-tool', 'v1', 'Test tool', 90, []);
    $directory = Mockery::mock(DigitalCapabilities::class);
    $directory->shouldReceive('find')->with($org->id, $kind, 'synthetic-tool', 'v1')->andReturn($capability);
    $directory->shouldReceive('find')->with($org->id, $kind, 'synthetic-tool', 'v2')->andReturn(null);
    app()->instance(DigitalCapabilities::class, $directory);
    $save = app(SavePurchasePolicyDraft::class);
    $publish = app(PublishPurchasePolicy::class);
    $digital = [...$terms, 'mode' => 'digital', 'fulfilment' => 'premium', 'access_window' => 'finite', 'feature_key' => 'synthetic-tool', 'capability_version' => 'v1', 'duration_days' => 30];
    expect(fn () => $save->handle($org, $actor, $offer, [...$digital, 'capability_version' => 'v2'], null))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, [...$digital, 'net' => '0'], null);
    expect(fn () => $publish->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, [...$digital, 'duration_days' => 91], $draft->id);
    expect(fn () => $publish->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, $digital, $draft->id);
    $approved = $publish->handle($org, $actor, $offer, $draft->id);
    $read = app(PreparedDigitalOffers::class);
    $code = str_replace('_', '-', $offer->code);
    $prepared = $read->find($org->id, $code, 'XOF', '2026-06-01');
    expect($prepared?->purchase->id)->toBe($approved->id)
        ->and($prepared?->capability?->version)->toBe('v1')
        ->and($prepared?->durationDays)->toBe(30)
        ->and($prepared?->generationQuota)->toBeNull();
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    expect($read->find($org->id, $code, 'XOF', '2026-06-01'))->toBeNull();
});

it('pins a single generation quota and allowed output format rather than a client-supplied quota', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-generation');
    $kind = FulfilmentKind::Generation;
    $capability = new DigitalCapability($kind, 'synthetic-generator', 'v1', 'Test generator', null, ['pdf']);
    $directory = Mockery::mock(DigitalCapabilities::class);
    $directory->shouldReceive('find')->with($org->id, $kind, 'synthetic-generator', 'v1')->andReturn($capability);
    app()->instance(DigitalCapabilities::class, $directory);
    $save = app(SavePurchasePolicyDraft::class);
    $publish = app(PublishPurchasePolicy::class);
    $digital = [...$terms, 'mode' => 'digital', 'fulfilment' => 'generation', 'access_window' => 'finite', 'access_days' => 30, 'feature_key' => 'synthetic-generator', 'capability_version' => 'v1'];
    $draft = $save->handle($org, $actor, $offer, [...$digital, 'output_format' => 'exe'], null);
    expect(fn () => $publish->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, [...$digital, 'output_format' => 'pdf', 'generation_quota' => 99], $draft->id);
    $publish->handle($org, $actor, $offer, $draft->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', '2026-06-01');
    expect($prepared?->generationQuota)->toBe(1)->and($prepared?->outputFormat)->toBe('pdf');
});

it('rejects a hidden or changed release before approval when current scope or exact metadata changes', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-release-scope');
    $released = new DigitalRelease(11, $org->id, 12, 13, 1, str_repeat('b', 64), 42, 'application/pdf', 'Reviewed');
    $changed = new DigitalRelease(11, $org->id, 12, 13, 1, str_repeat('c', 64), 42, 'application/pdf', 'Reviewed');
    $choices = Mockery::mock(DigitalReleaseChoices::class);
    $choices->shouldReceive('canSelect')->withArgs(fn ($user, $organization, $id) => $user->id === $actor->user_id && $organization->id === $org->id && $id === 11)->andReturn(false, true, true, false);
    app()->instance(DigitalReleaseChoices::class, $choices);
    $directory = Mockery::mock(EligibleDigitalReleases::class);
    $directory->shouldReceive('find')->with($org->id, 11)->andReturn($released, $changed);
    app()->instance(EligibleDigitalReleases::class, $directory);
    $save = app(SavePurchasePolicyDraft::class);
    $publish = app(PublishPurchasePolicy::class);
    $digital = [...$terms, 'mode' => 'digital', 'fulfilment' => 'software', 'access_window' => 'non_expiring', 'release_id' => 11];
    expect(fn () => $save->handle($org, $actor, $offer, $digital, null))->toThrow(ValidationException::class);
    $draft = $save->handle($org, $actor, $offer, $digital, null);
    expect(fn () => $publish->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    expect(fn () => $publish->handle($org, $actor, $offer, $draft->id))->toThrow(ValidationException::class);
    expect(OfferPurchasePolicy::query()->where('organization_id', $org->id)->where('status', 'approved')->count())->toBe(0);
});

it('checks visibility once per release on a policy page and hides restricted release metadata', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-scope-view');
    $release = new DigitalRelease(72, $org->id, 18, 22, 2, str_repeat('a', 64), 2048, 'application/pdf', 'Restricted label');
    $directory = Mockery::mock(EligibleDigitalReleases::class);
    $directory->shouldReceive('find')->with($org->id, 72)->twice()->andReturn($release);
    app()->instance(EligibleDigitalReleases::class, $directory);
    $choices = Mockery::mock(DigitalReleaseChoices::class);
    $choices->shouldReceive('canSelect')->withArgs(fn ($user, $organization, $id) => $user->id === $actor->user_id && $organization->id === $org->id && $id === 72)->times(3)->andReturn(true, true, false);
    app()->instance(DigitalReleaseChoices::class, $choices);
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [...$terms, 'mode' => 'digital', 'fulfilment' => 'template', 'access_window' => 'non_expiring', 'release_id' => 72], null);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $this->withoutVite()->actingAs($actor->user)->get("/work/{$org->slug}/catalogue/offers/{$offer->id}/purchase-policy")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('catalogue/purchase-policy')->where('selectedRelease', null)
            ->missing('latest.terms.release')->missing('latest.terms.release_id')
            ->missing('approved.terms.release')->missing('approved.terms.release_id'));
});

it('requires an explicit reviewed verified-settlement access window for a new generation policy', function () {
    [$org, $actor, $offer, $terms] = commercePolicyFixture('commerce-window-generation');
    $kind = FulfilmentKind::Generation;
    $capability = new DigitalCapability($kind, 'synthetic-generator', 'v1', 'Test generator', null, ['pdf']);
    $directory = Mockery::mock(DigitalCapabilities::class);
    $directory->shouldReceive('find')->with($org->id, $kind, 'synthetic-generator', 'v1')->andReturn($capability);
    app()->instance(DigitalCapabilities::class, $directory);
    $save = app(SavePurchasePolicyDraft::class);
    $publish = app(PublishPurchasePolicy::class);
    $digital = [...$terms, 'mode' => 'digital', 'fulfilment' => 'generation', 'feature_key' => 'synthetic-generator', 'capability_version' => 'v1', 'output_format' => 'pdf'];
    $missing = $save->handle($org, $actor, $offer, $digital, null);
    expect(fn () => $publish->handle($org, $actor, $offer, $missing->id))->toThrow(ValidationException::class);
    $forever = $save->handle($org, $actor, $offer, [...$digital, 'access_window' => 'non_expiring'], $missing->id);
    expect(fn () => $publish->handle($org, $actor, $offer, $forever->id))->toThrow(ValidationException::class);
    $finite = $save->handle($org, $actor, $offer, [...$digital, 'access_window' => 'finite', 'access_days' => 30], $forever->id);
    $approved = $publish->handle($org, $actor, $offer, $finite->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', '2026-06-01');
    expect($prepared?->purchase->id)->toBe($approved->id)
        ->and($prepared?->accessWindow?->durationDays)->toBe(30)
        ->and($prepared?->accessWindow?->startBasis)->toBe('verified_settlement')
        ->and($prepared?->accessWindow?->nonExpiring)->toBeFalse();
});

it('does not offer a retained legacy approved v1 policy for new purchase until its access window is reviewed', function () {
    [$org, $actor, $offer, $prepared] = DigitalOrderFixture::create('catalogue-window-legacy');
    $policy = OfferPurchasePolicy::query()->findOrFail($prepared->purchase->id);
    $terms = $policy->terms;
    unset($terms['access_window'], $terms['access_days'], $terms['reviewed_access_window']);
    // Synthetic import-shaped v1 approved row, not an application edit.
    DB::table('offer_purchase_policies')->where('id', $policy->id)->update(['terms' => json_encode($terms, JSON_THROW_ON_ERROR)]);
    $read = app(PreparedDigitalOffers::class);
    expect($read->find($org->id, $prepared->purchase->offerCode, 'XOF', today()->toDateString()))->toBeNull()
        ->and($read->reviewCandidate($org->id, $prepared->purchase->offerCode, today()->toDateString()))->toBeFalse()
        ->and($policy->refresh()->terms)->not->toHaveKey('reviewed_access_window');
});
