<?php

use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Finance\Models\Invoice;
use Modules\Portal\Services\Commerce\ManageEntitlementRestrictions;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;

function actualFileGrantForDownload(): array
{
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('download-fixture');
    config(['app.public_site_organization' => $org->slug, 'commerce-delivery.enabled' => false]);
    auth()->guard('web')->setUser($buyer);
    $intent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intent, str_replace('_', '-', $prepared->purchase->offerCode), $prepared->purchase->currency, $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
    if ($accepted === null) {
        throw new LogicException('Synthetic accepted order missing.');
    }
    $order = $accepted->order;
    $invoice = Invoice::query()->create(['organization_id' => $org->id, 'account_id' => $order->accountId, 'legal_entity_id' => $order->sellerId, 'reference' => 'SYNTHETIC-DOWNLOAD', 'issued_on' => now()->toDateString(), 'due_on' => now()->toDateString(), 'currency' => $order->currency, 'status' => 'paid']);
    // Explicit synthetic settlement authority only. No real payment or provider.
    $snapshot = new VerifiedOrderSettlementSnapshot($org->id, $order->orderId, $order->lineId, $order->accountId, $order->sellerId, $invoice->id,
        $order->currency, $order->minorUnits, $order->total, $order->total, str_repeat('a', 64), 1, $order->acceptedAt);
    $finance = Mockery::mock(OrderSettlementAuthority::class);
    $finance->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn($snapshot);
    app()->instance(OrderSettlementAuthority::class, $finance);
    $holds = Mockery::mock(OrderAccessHolds::class);
    $holds->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn(new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0));
    app()->instance(OrderAccessHolds::class, $holds);
    $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    if ($grant === null) {
        throw new LogicException('Synthetic exact file grant missing.');
    }

    return [$org, $buyer, $grant, $accepted];
}

it('lists only retained current buyer file grants and never exposes a link while inactive', function () {
    [$org, $buyer, $grant, $accepted] = actualFileGrantForDownload();
    $url = '/portal/commerce/downloads';
    $this->withoutVite()->actingAs($buyer)->get($url)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('portal/commerce-downloads')->has('downloads', 1)
            ->where('downloads.0.id', $grant->id)->where('downloads.0.reference', $accepted->order->reference)
            ->missing('downloads.0.delivery')->missing('downloads.0.snapshotDigest')->missing('downloads.0.buyerUserId')->where('selected', null));
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.available', false)->where('selected.downloadUrl', null)->where('selected.csrf', null));
    $this->post($url.'/'.$grant->id)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($url.'?grant='.$grant->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('downloads', 0)->where('selected', null));
    $this->post($url.'/'.$grant->id)->assertNotFound();
    $buyer->forceFill(['email_verified_at' => now()->subMinute()])->save();
    $this->actingAs($buyer)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->has('downloads', 0));
});

it('downloads exactly approved private fixture bytes only through actual current file authority and no public asset route', function () {
    [$org, $buyer, $grant, $accepted] = actualFileGrantForDownload();
    config(['commerce-delivery.enabled' => true]);
    $url = '/portal/commerce/downloads';
    $this->withoutVite()->actingAs($buyer)->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.available', true)
        ->where('selected.downloadUrl', $url.'/'.$grant->id)->missing('selected.release')->missing('selected.orderId'));
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->not->toBeNull();
    $response = $this->post($url.'/'.$grant->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toBe('Synthetic purchased file');
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'commerce.download.authorized')->count())->toBe(1);
    $this->post($url.'/'.$grant->id, [], ['Range' => 'bytes=0-2'])->assertNotFound();
    $this->get($url.'/'.$grant->id)->assertNotFound();
    $lock = Cache::lock('commerce-private-download-preparation', 30);
    expect($lock->get())->toBeTrue();
    try {
        $this->post($url.'/'.$grant->id)->assertStatus(429);
    } finally {
        $lock->release();
    }
    $this->actingAs(User::factory()->create())->post($url.'/'.$grant->id)->assertNotFound();
});

it('does not emit prepared bytes if the actual grant is restricted before streaming starts', function () {
    [$org, $buyer, $grant] = actualFileGrantForDownload();
    config(['commerce-delivery.enabled' => true]);
    $url = '/portal/commerce/downloads';
    $this->withoutVite()->actingAs($buyer);
    $response = $this->post($url.'/'.$grant->id)->assertOk();
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $this->actingAs($actor->user);
    app(ManageEntitlementRestrictions::class)->hold($org, $actor, $grant->id, 0, 'Synthetic restriction review');
    $this->actingAs($buyer);
    expect($response->streamedContent())->toBe('');
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.available', false)->where('selected.downloadUrl', null));
    $this->post($url.'/'.$grant->id)->assertNotFound();
});

it('does not invoke the current access authority for the bounded retained metadata list', function () {
    [$org, $buyer] = actualFileGrantForDownload();
    config(['commerce-delivery.enabled' => true]);
    $authority = Mockery::mock(PrivateDigitalDeliveryAuthority::class);
    $authority->shouldReceive('current')->never();
    app()->instance(PrivateDigitalDeliveryAuthority::class, $authority);
    $this->withoutVite()->actingAs($buyer)->get('/portal/commerce/downloads')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('downloads', 1)->where('selected', null));
});
