<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Actions\ToggleOfferStatus;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Catalogue\Services\PurchasePolicyTerms;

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
