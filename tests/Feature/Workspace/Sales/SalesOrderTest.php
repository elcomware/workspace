<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Models\Offer;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\OrderRegister;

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
    $order = $request->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    expect(app(AcceptedOrders::class)->find($other->id, $order->id))->toBeNull()
        ->and(SalesOrder::query()->where('organization_id', $other->id)->count())->toBe(0);
});

it('uses authorized routes and server pricing with bounded register and order detail', function () {
    [$org,$actor,$account,$offer,$policy,$code] = salesOrderFixture('sales-order-routes');
    [$other,$otherActor] = salesOrderFixture('sales-order-routes-other');
    $path = "/work/{$org->slug}/sales/orders";
    $this->actingAs($otherActor->user)->getJson($path.'/options')->assertNotFound();
    $this->actingAs($actor->user)->getJson($path.'/options?offer_search=synthetic')->assertOk()->assertJsonPath('offers.0.id', $policy)
        ->assertJsonPath('accounts.0.id', $account->id)->assertJsonMissingPath('offers.0.terms_en');
    $this->post($path, ['account_id' => $account->id, 'offer_code' => $code, 'currency' => 'XOF', 'policy_id' => $policy, 'request_id' => (string) Str::uuid(), 'total' => '1'])->assertRedirect();
    $order = SalesOrder::query()->where('organization_id', $org->id)->sole();
    expect($order->total)->toBe('1125.0000');
    $this->withoutVite()->get($path.'?open='.$order->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('sales/orders')->where('selected.id', $order->id)->where('table.rows.0.total', '1125.0000'));
    $this->from($path.'?open='.$order->id)->patch($path.'/'.$order->id.'/confirm', ['revision' => 1])->assertRedirect();
    $this->from($path.'?open='.$order->id)->patch($path.'/'.$order->id.'/accept', ['revision' => 2, 'buyer_accepted_on' => now()->toDateString(), 'acceptance_reference' => 'TEST-PAPER'])->assertRedirect();
    expect(app(AcceptedOrders::class)->find($org->id, $order->id)?->orderId)->toBe($order->id);
    DB::enableQueryLog();
    app(OrderRegister::class)->forOrganization($org, $order->id);
    $small = count(DB::getQueryLog());
    DB::disableQueryLog();
    for ($i = 0; $i < 25; $i++) {
        app(RequestOrder::class)->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    }
    DB::flushQueryLog();
    DB::enableQueryLog();
    $register = app(OrderRegister::class)->forOrganization($org, $order->id);
    $large = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($large)->toBe($small)->toBeLessThan(30)->and($register['table']['rows'])->toHaveCount(10);
});

it('preserves populated immutable order records when a migration rollback is requested', function () {
    [$org, $actor, $account, $offer, $policy, $code] = salesOrderFixture('sales-order-retention');
    $order = app(RequestOrder::class)->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    $migration = require base_path('Modules/Sales/database/migrations/2026_12_25_043100_create_sales_orders.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Orders must be preserved');
    expect(SalesOrder::query()->find($order->id)?->total)->toBe('1125.0000')
        ->and(SalesOrderLine::query()->where('sales_order_id', $order->id)->count())->toBe(1);
});

it('preserves an original staff-requested order and distinguishes its canonical origin after the additive migration', function () {
    [$org, $actor, $account, $offer, $policy, $code] = salesOrderFixture('sales-order-origin');
    $order = app(RequestOrder::class)->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    expect($order->refresh()->origin)->toBe('fixed_request')
        ->and($order->requested_by)->toBe($actor->id)
        ->and($order->commerce_buyer_id)->toBeNull()
        ->and($order->line?->origin)->toBe('fixed_request')
        ->and($order->line?->digital_delivery)->toBeNull();
    $confirmed = app(ReviewOrder::class)->confirm($org, $actor, $order, 1);
    $accepted = app(ReviewOrder::class)->accept($org, $actor, $confirmed, 2, now()->toDateString(), 'REVIEW-1');
    expect(app(AcceptedOrders::class)->find($org->id, $accepted->id)?->origin)->toBe('fixed_request');
});

it('allows an empty digital downgrade without destroying existing fixed orders on PostgreSQL', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL constraint downgrade is verified in the isolated PostgreSQL run.');
    }
    [$org, $actor, $account, $offer, $policy, $code] = salesOrderFixture('sales-origin-fixed-downgrade');
    $order = app(RequestOrder::class)->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    expect(fn () => DB::transaction(fn () => DB::table('sales_orders')->where('id', $order->id)->update(['requested_by' => null])))
        ->toThrow(QueryException::class);
    $migration = require base_path('Modules/Sales/database/migrations/2026_12_25_050800_add_verified_digital_order_origin.php');
    $migration->down();
    expect(DB::table('sales_orders')->where('id', $order->id)->value('requested_by'))->toBe($actor->id)
        ->and(DB::table('sales_order_lines')->where('sales_order_id', $order->id)->count())->toBe(1);
    $migration->up();
    expect(SalesOrder::query()->findOrFail($order->id)->origin)->toBe('fixed_request');
});

it('requires independent order operations and projects exact navigation and read-only controls', function (): void {
    $this->withoutVite();
    [$org, $actor, $account, $offer, $policy, $code] = salesOrderFixture('sales-resource-order');
    $order = app(RequestOrder::class)->handle($org, $actor, $account->id, $code, 'XOF', $policy, (string) Str::uuid());
    $permissions = Permission::query()->where('organization_id', $org->id)
        ->whereIn('code', ['sales.orders.view', 'sales.orders.manage', 'sales.orders.confirm', 'sales.orders.export', 'access.client_accounts.view'])->get()->keyBy('code');
    $role = Role::create(['organization_id' => $org->id, 'code' => 'order_reader', 'title' => 'Order reader']);
    $role->permissions()->attach([$permissions['sales.orders.view']->id => ['organization_id' => $org->id]]);
    $reader = User::factory()->create();
    $member = app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'order_reader', $actor);
    $path = '/work/'.$org->slug.'/sales/orders';
    $this->actingAs($reader)->get($path.'?open='.$order->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('selected.id', $order->id)
        ->where('orderOperations.create', false)->where('orderOperations.confirm', false)->where('orderOperations.accept', false)->where('orderOperations.cancel', false)->where('orderOperations.export', false)
        ->where('workspace.navigation.canViewSalesOrders', true));
    $this->getJson($path.'/options')->assertForbidden();
    $this->patchJson($path.'/'.$order->id.'/confirm', ['revision' => 1])->assertForbidden();
    expect(fn () => app(ReviewOrder::class)->confirm($org, $member, $order, 1))->toThrow(AuthorizationException::class);
    expect($order->fresh()->status)->toBe('requested');
    $role->permissions()->attach([$permissions['sales.orders.manage']->id => ['organization_id' => $org->id]]);
    $this->getJson($path.'/options')->assertOk();
    $this->get($path)->assertInertia(fn (AssertableInertia $p) => $p->where('orderOperations.create', true)->where('orderOperations.confirm', false)->where('orderOperations.export', false));
    $this->patchJson($path.'/'.$order->id.'/confirm', ['revision' => 1])->assertForbidden();
    $role->permissions()->attach([$permissions['sales.orders.confirm']->id => ['organization_id' => $org->id]]);
    $this->patchJson($path.'/'.$order->id.'/confirm', ['revision' => 1])->assertRedirect();
    expect($order->fresh()->status)->toBe('confirmed');
    $this->patchJson($path.'/'.$order->id.'/accept', ['revision' => 2])->assertForbidden();
    $role->permissions()->attach([$permissions['sales.orders.export']->id => ['organization_id' => $org->id]]);
    $this->get($path)->assertInertia(fn (AssertableInertia $p) => $p->where('orderOperations.export', true));
    $role->permissions()->sync([$permissions['access.client_accounts.view']->id => ['organization_id' => $org->id]]);
    $this->get($path)->assertForbidden();
    $this->getJson($path.'/options')->assertForbidden();
});
