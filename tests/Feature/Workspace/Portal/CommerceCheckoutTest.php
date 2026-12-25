<?php

use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Sales\Models\SalesOrder;
use Tests\Support\Commerce\DigitalOrderFixture;

it('keeps the public and buyer review disabled by default and preserves the existing offer enquiry', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('commerce-review-off');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => false]);
    $code = str_replace('_', '-', $offer->code);
    $this->withoutVite()->get('/en/offers/'.$code.'/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('site/offer')->where('purchaseReviewUrl', null));
    $this->actingAs($buyer)->get('/portal/commerce/review/'.$code)->assertNotFound();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('accepts only the actually reviewed exact digital terms and shows a redacted buyer order without asserting payment', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('commerce-review-on');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true]);
    $code = str_replace('_', '-', $offer->code);
    $reviewUrl = '/portal/commerce/review/'.$code;
    $this->withoutVite()->get('/en/offers/'.$code.'/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('site/offer')->where('purchaseReviewUrl', $reviewUrl));
    $this->get($reviewUrl)->assertRedirect();
    expect(app(PreparedDigitalOffers::class)->findCurrent($org->id, $code, today()->toDateString())?->purchase->currency)->toBe('XOF');

    $this->actingAs($buyer)->get($reviewUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/commerce-review')
        ->where('product.total', $prepared->purchase->total)->where('product.termsEn', 'Terms')
        ->where('product.accessWindow.startBasis', 'verified_settlement')->where('product.accessWindow.nonExpiring', true)->where('product.accessWindow.durationDays', null)
        ->missing('product.release')->missing('product.publicationHash')->missing('digest')->has('reviewHandle'));
    $witness = session()->get('commerce.current_review');
    expect($witness)->toBeArray();
    $handle = $witness['handle'];
    $this->get($reviewUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->where('reviewHandle', $handle));
    $this->postJson('/portal/commerce/review', ['review' => $handle, 'accepted' => false])->assertUnprocessable();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);

    $before = DB::table('payments')->where('organization_id', $org->id)->count();
    $next = $this->postJson('/portal/commerce/review', ['review' => $handle, 'accepted' => true])->assertOk()->json('next');
    $this->postJson('/portal/commerce/review', ['review' => $handle, 'accepted' => true])->assertOk()->assertJsonPath('next', $next);
    $order = SalesOrder::query()->where('organization_id', $org->id)->sole();
    expect($order->total)->toBe($prepared->purchase->total);
    $this->get($next)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('portal/commerce-orders')->has('orders', 1)
            ->where('acceptedReference', $order->reference)->where('orders.0.reference', $order->reference)
            ->missing('orders.0.intentId')->missing('orders.0.snapshotDigest')->missing('orders.0.buyerUserId'));
    expect(DB::table('payments')->where('organization_id', $org->id)->count())->toBe($before);
    expect(DB::table('portal_access')->where('organization_id', $org->id)->count())->toBe(0);

    $this->actingAs(User::factory()->create())->get('/portal/commerce/orders')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('portal/commerce-orders')->has('orders', 0)->where('acceptedReference', null));
    $buyer->forceFill(['email_verified_at' => now()->subMinute()])->save();
    $this->actingAs($buyer)->get('/portal/commerce/orders')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('portal/commerce-orders')->has('orders', 0));
});

it('requires fresh review when the buyer verification epoch changes', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('commerce-review-stale');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true]);
    $url = '/portal/commerce/review/'.str_replace('_', '-', $offer->code);
    $this->withoutVite()->actingAs($buyer)->get($url)->assertOk();
    $handle = session()->get('commerce.current_review')['handle'];
    $buyer->forceFill(['email_verified_at' => now()->subMinute()])->save();
    $this->actingAs($buyer)->postJson('/portal/commerce/review', ['review' => $handle, 'accepted' => true])->assertUnprocessable();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('never accepts previously presented terms after the published offer changes', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('commerce-review-policy-stale');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true]);
    $url = '/portal/commerce/review/'.str_replace('_', '-', $offer->code);
    $this->withoutVite()->actingAs($buyer)->get($url)->assertOk();
    $handle = session()->get('commerce.current_review')['handle'];
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    $this->postJson('/portal/commerce/review', ['review' => $handle, 'accepted' => true])->assertUnprocessable();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('keeps public review discovery out of private release storage and still refuses an ineligible authenticated review', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('commerce-review-metadata');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true]);
    $code = str_replace('_', '-', $offer->code);
    $reviewUrl = '/portal/commerce/review/'.$code;
    // The public candidate never invokes the Media directory, which otherwise inspects current private storage.
    $releases = Mockery::mock(EligibleDigitalReleases::class);
    $releases->shouldReceive('find')->never();
    $releases->shouldReceive('verifyStoredBytes')->never();
    app()->instance(EligibleDigitalReleases::class, $releases);
    $this->withoutVite()->get('/en/offers/'.$code.'/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('site/offer')->where('purchaseReviewUrl', $reviewUrl));
    // On signed-in review, the real delivery eligibility boundary must still be consulted.
    $withdrawn = Mockery::mock(EligibleDigitalReleases::class);
    $withdrawn->shouldReceive('find')->once()->andReturn(null);
    $withdrawn->shouldReceive('verifyStoredBytes')->never();
    app()->instance(EligibleDigitalReleases::class, $withdrawn);
    $this->actingAs($buyer)->get($reviewUrl)->assertNotFound();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);
});
