<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Models\Offer;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

/** @return array{Organization,Membership,Account,Offer,int,string} */
function salesOrderFixture(string $slug, string $net = '1000'): array
{
    $user = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($user, 'Synthetic orders', $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $organization->id)->firstOrFail();
    $account = Account::query()->create(['organization_id' => $organization->id, 'name' => 'Synthetic client', 'kind' => 'client', 'status' => 'active']);
    $offer = app(SaveOfferEntry::class)->handle($organization, $actor, null, ['service' => 'technology', 'price' => 999, 'en' => ['title' => 'Synthetic package'], 'fr' => ['title' => 'Forfait test']], 'publish');
    $seller = app(LegalEntities::class)->primary($organization->id);
    $draft = app(SavePurchasePolicyDraft::class)->handle($organization, $actor, $offer, [
        'mode' => 'fixed_request', 'fulfilment' => 'service', 'seller_id' => $seller?->id, 'currency' => 'XOF', 'minor_units' => 0,
        'net' => $net, 'tax_rate' => '12.5', 'tax_policy' => 'Synthetic test only', 'terms_version' => 'test-1',
        'scope_en' => 'Scope one', 'scope_fr' => 'Périmètre test', 'terms_en' => 'Terms one', 'terms_fr' => 'Conditions test',
        'effective_from' => now()->subDay()->toDateString(), 'effective_to' => now()->addDay()->toDateString(),
    ], null);
    $reviewed = app(PublishPurchasePolicy::class)->handle($organization, $actor, $offer, $draft->id);

    return [$organization, $actor, $account, $offer, $reviewed->id, str_replace('_', '-', $offer->code)];
}

it('requests an exact current package once and accepts only explicitly recorded buyer agreement', function () {
    [$org,$actor,$account,$offer,$policy,$code] = salesOrderFixture('sales-order-lifecycle');
    $options = app(PurchasableOffers::class)->options($org->id, 'synthetic', now()->toDateString());
    expect($options)->toHaveCount(1)->and($options[0]->id)->toBe($policy);
    $request = app(RequestOrder::class);
    $review = app(ReviewOrder::class);
    $read = app(AcceptedOrders::class);
    $id = (string) Str::uuid();
    $before = DB::table('invoices')->where('organization_id', $org->id)->count();
    $order = $request->handle($org, $actor, $account->id, $code, 'XOF', $policy, $id);
    expect($request->handle($org, $actor, $account->id, $code, 'XOF', $policy, $id)->id)->toBe($order->id)
        ->and(SalesOrderLine::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and($order->net)->toBe('1000.0000')->and($order->tax)->toBe('125.0000')->and($order->total)->toBe('1125.0000')
        ->and($order->reference)->toStartWith('ORD-')->and($read->find($org->id, $order->id))->toBeNull();
    expect(fn () => $request->handle($org, $actor, $account->id, $code, 'EUR', $policy, $id))->toThrow(ValidationException::class);
    expect(fn () => $review->accept($org, $actor, $order, 1, now()->toDateString(), 'TEST-1'))->toThrow(ValidationException::class);
    $confirmed = $review->confirm($org, $actor, $order, 1);
    expect($confirmed->status)->toBe('confirmed')->and($confirmed->revision)->toBe(2)->and($read->find($org->id, $order->id))->toBeNull();
    expect(fn () => $review->accept($org, $actor, $confirmed, 2, now()->toDateString(), ' '))->toThrow(ValidationException::class);
    $accepted = $review->accept($org, $actor, $confirmed, 2, now()->toDateString(), 'TEST-1');
    expect($accepted->status)->toBe('accepted')
        ->and($review->accept($org, $actor, $confirmed, 2, now()->toDateString(), 'TEST-1')->id)->toBe($accepted->id)
        ->and($read->find($org->id, $order->id)?->total)->toBe('1125.0000')
        ->and($read->find($org->id, $order->id)?->termsFr)->toBe('Conditions test')
        ->and(DB::table('invoices')->where('organization_id', $org->id)->count())->toBe($before);
    expect(fn () => $review->accept($org, $actor, $confirmed, 2, now()->toDateString(), 'CHANGED'))->toThrow(ValidationException::class);
    expect(fn () => $review->cancel($org, $actor, $accepted, 3, 'Not permitted'))->toThrow(ValidationException::class);
});

it('rejects stale offer versions without rewriting commercial history and supports only pre-acceptance cancellation', function () {
    [$org,$actor,$account,$offer,$policy,$code] = salesOrderFixture('sales-order-stale', '0');
    $request = app(RequestOrder::class);
    $review = app(ReviewOrder::class);
    $order = $request->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    expect($order->total)->toBe('0.0000');
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    expect(fn () => $review->confirm($org, $actor, $order, 1))->toThrow(ValidationException::class);
    expect(fn () => $request->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid()))->toThrow(ValidationException::class);
    $cancel = $review->cancel($org, $actor, $order, 1, 'Synthetic cancellation');
    expect($cancel->status)->toBe('cancelled')->and($cancel->total)->toBe('0.0000')
        ->and($cancel->line?->purchase_policy_id)->toBe($policy)
        ->and(app(AcceptedOrders::class)->find($org->id, $order->id))->toBeNull();
});

it('isolates order permissions and foreign accounts and blocks unapproved price', function () {
    [$org,$actor,$account,$offer,$policy,$code] = salesOrderFixture('sales-order-alpha');
    [$other,$otherActor,$otherAccount] = salesOrderFixture('sales-order-bravo');
    $request = app(RequestOrder::class);
    expect(fn () => $request->handle($org, $otherActor, $account->id, $code, 'XOF', $policy, (string) Str::uuid()))->toThrow(AuthorizationException::class);
    expect(fn () => $request->handle($org, $actor, $account->id, $code, 'XOF', $policy + 1, (string) Str::uuid()))->toThrow(ValidationException::class);
    expect(fn () => $request->handle($org, $actor, $otherAccount->id, $code, 'XOF', $policy, (string) Str::uuid()))->toThrow(ModelNotFoundException::class);
    $order = $request->handle($org,$actor,$account->id,$code,'XOF',$policy,(string) Str::uuid());
    expect(app(AcceptedOrders::class)->find($other->id,$order->id))->toBeNull()
        ->and(SalesOrder::query()->where('organization_id',$other->id)->count())->toBe(0);
});
