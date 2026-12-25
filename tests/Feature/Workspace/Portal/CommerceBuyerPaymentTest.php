<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Sales\Models\SalesOrder;
use Tests\Support\Commerce\DigitalOrderFixture;

it('shows only the signed buyers selected accepted order and never treats return parameters as payment', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('commerce-buyer-payment-detail');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true]);
    $this->withoutVite()->actingAs($buyer)->get('/portal/commerce/review/'.str_replace('_', '-', $offer->code))->assertOk();
    $this->postJson('/portal/commerce/review', ['review' => session()->get('commerce.current_review')['handle'], 'accepted' => true])->assertOk();
    $order = SalesOrder::query()->where('organization_id', $org->id)->sole();
    $path = '/portal/commerce/orders/'.$order->reference.'/payment';

    $this->get($path.'?status=paid&token=not-a-trusted-return')->assertRedirect($path)
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($path)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex')
        ->assertInertia(fn (Assert $page) => $page->component('portal/commerce-payment')->where('order.reference', $order->reference)
            ->where('order.total', $prepared->purchase->total)->where('payment.state', 'unavailable')->where('payment.startUrl', null)->where('payment.redirectUrl', null)
            ->missing('order.id')->missing('payment.providerToken')->missing('payment.hostedUrl'));
    $this->post($path.'/start', ['amount' => '1', 'status' => 'paid'])->assertNotFound();

    $this->get('/portal/commerce/return?status=paid&token=not-a-trusted-return')->assertRedirect('/portal/commerce/orders')
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->actingAs(User::factory()->create())->get($path)->assertNotFound();
    expect(DB::table('payments')->where('organization_id', $org->id)->count())->toBe(0);
    expect(DB::table('hosted_checkout_reservations')->where('organization_id', $org->id)->count())->toBe(0);
});
