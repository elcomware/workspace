<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\NullAcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Portal\Models\CommerceBuyerBinding;
use Modules\Portal\Models\CommerceBuyerClaim;
use Modules\Portal\Services\CommerceBuyerClaims;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\SalesOrder;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('binds only the verified selected buyer to the exact accepted order after one-time proof', function () {
    [$org, $actor, $account, $contact, $order] = commerceBuyerFixture('buyer-proof');
    config(['workspace.public_registration' => false]);
    Notification::fake();
    $claims = app(CommerceBuyerClaims::class);
    $proof = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    $recipient = User::where('email', $contact->email)->sole();
    $claim = CommerceBuyerClaim::findOrFail($proof->id);
    expect($recipient->hasVerifiedEmail())->toBeFalse()
        ->and($claim->token_hash)->toBe(hash('sha256', $proof->token()))
        ->and($claim->token_hash)->not->toBe($proof->token())
        ->and(json_encode($proof, JSON_THROW_ON_ERROR))->not->toContain($proof->token())
        ->and(app(BuyerOrderAccess::class)->find($recipient, $org->id, $order->id))->toBeNull();
    expect(fn () => $claims->accept($org, $recipient, $order->id, $claim->id, $claim->token_hash))->toThrow(HttpException::class);
    $recipient->forceFill(['email_verified_at' => now()])->save();
    expect(fn () => $claims->accept($org, User::factory()->create(), $order->id, $claim->id, $claim->token_hash))->toThrow(HttpException::class);
    $binding = $claims->accept($org, $recipient, $order->id, $claim->id, $claim->token_hash);
    $snapshot = app(AcceptedOrders::class)->find($org->id, $order->id);
    expect($snapshot)->not->toBeNull();
    $secondOrder = app(RequestOrder::class)->handle($org, $actor, $account->id, str_replace('_', '-', $snapshot->offerCode), $snapshot->currency, $snapshot->purchasePolicyId, (string) Str::uuid());
    $secondConfirmed = app(ReviewOrder::class)->confirm($org, $actor, $secondOrder, $secondOrder->revision);
    $secondAccepted = app(ReviewOrder::class)->accept($org, $actor, $secondConfirmed, $secondConfirmed->revision, now()->toDateString(), 'Synthetic second acceptance');
    expect(fn () => $claims->accept($org, $recipient, $secondAccepted->id, $claim->id, $claim->token_hash))->toThrow(ModelNotFoundException::class);
    expect(app(BuyerOrderAccess::class)->find($recipient, $org->id, $secondAccepted->id))->toBeNull();
    expect($binding->organizationId)->toBe($org->id)
        ->and($binding->orderId)->toBe($order->id)
        ->and($binding->accountId)->toBe($account->id)
        ->and($binding->userId)->toBe($recipient->id)
        ->and(app(BuyerOrderAccess::class)->find($recipient, $org->id, $order->id))->toEqual($binding);
    expect(fn () => $claims->accept($org, $recipient, $order->id, $claim->id, $claim->token_hash))->toThrow(HttpException::class);
    $row = (array) DB::table('commerce_buyer_bindings')->where('id', $binding->bindingId)->first();
    unset($row['id']);
    $row['order_id'] = $secondAccepted->id;
    expect(fn () => DB::transaction(fn () => DB::table('commerce_buyer_bindings')->insert($row)))->toThrow(QueryException::class);
    expect(DB::table('memberships')->where('user_id', $recipient->id)->exists())->toBeFalse()
        ->and(DB::table('portal_access')->where('user_id', $recipient->id)->exists())->toBeFalse()
        ->and(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'commerce.buyer_claim.accepted')->count())->toBe(1);
    Notification::assertNothingSent();
});

it('does not prepare claims for arbitrary contacts, unknown or unavailable orders, or unreviewed buyers', function () {
    [$org, $actor, $account, $contact, $order] = commerceBuyerFixture('buyer-invalid');
    [$outside, $outsider, , $foreignContact] = commerceBuyerFixture('buyer-foreign');
    $claims = app(CommerceBuyerClaims::class);
    $alternate = commerceBuyerAccount($org, $actor, 'Other account');
    $wrongContact = commerceBuyerContact($org, $actor, $alternate, 'different@example.test');
    expect(fn () => $claims->prepare($org, $actor, $order->id, $wrongContact->id, true))->toThrow(ValidationException::class);
    expect(fn () => $claims->prepare($org, $actor, $order->id, $foreignContact->id, true))->toThrow(ValidationException::class);
    expect(fn () => $claims->prepare($org, $outsider, $order->id, $contact->id, true))->toThrow(AuthorizationException::class);
    expect(fn () => $claims->prepare($org, $actor, $order->id, $contact->id, 'false'))->toThrow(ValidationException::class);
    expect(fn () => $claims->prepare($org, $actor, 999999, $contact->id, true))->toThrow(ValidationException::class);
    $sameSellerStaff = commerceBuyerContact($org, $actor, $account, $actor->user->email);
    expect(fn () => $claims->prepare($org, $actor, $order->id, $sameSellerStaff->id, true))->toThrow(ValidationException::class);
    app()->instance(AcceptedOrders::class, new NullAcceptedOrders);
    expect(fn () => app(CommerceBuyerClaims::class)->prepare($org, $actor, $order->id, $contact->id, true))->toThrow(ValidationException::class);
    expect(DB::table('commerce_buyer_claims')->count())->toBe(0)
        ->and(User::whereIn('email', [$contact->email, $wrongContact->email, $foreignContact->email])->count())->toBe(0);
});

it('invalidates superseded, revoked, expired and changed-contact proofs', function () {
    [$org, $actor, , $contact, $order] = commerceBuyerFixture('buyer-proof-expiry');
    $claims = app(CommerceBuyerClaims::class);
    $first = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    $buyer = User::where('email', $contact->email)->sole();
    $buyer->forceFill(['email_verified_at' => now()])->save();
    $second = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    expect(fn () => $claims->accept($org, $buyer, $order->id, $first->id, hash('sha256', $first->token())))->toThrow(HttpException::class);
    $claims->revokeClaim($org, $actor, $order->id, $second->id);
    expect(fn () => $claims->accept($org, $buyer, $order->id, $second->id, hash('sha256', $second->token())))->toThrow(HttpException::class);
    $third = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    $contact->forceFill(['email' => 'changed@example.test'])->save();
    expect(fn () => $claims->accept($org, $buyer, $order->id, $third->id, hash('sha256', $third->token())))->toThrow(HttpException::class);
    $contact->forceFill(['email' => $buyer->email])->save();
    Carbon::setTestNow(now()->addHours(49));
    try {
        expect(fn () => $claims->accept($org, $buyer, $order->id, $third->id, hash('sha256', $third->token())))->toThrow(HttpException::class);
    } finally {
        Carbon::setTestNow();
    }
    expect(CommerceBuyerBinding::count())->toBe(0);
});

it('keeps buyer history without granting after email change, seller revocation or account deletion', function () {
    [$org, $actor, , $contact, $order] = commerceBuyerFixture('buyer-retained');
    $claims = app(CommerceBuyerClaims::class);
    $proof = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    $buyer = User::where('email', $contact->email)->sole();
    $buyer->forceFill(['email_verified_at' => now()])->save();
    $binding = $claims->accept($org, $buyer, $order->id, $proof->id, hash('sha256', $proof->token()));
    $read = app(BuyerOrderAccess::class);
    $buyer->forceFill(['email' => 'new@example.test', 'email_verified_at' => now()])->save();
    expect($read->find($buyer, $org->id, $order->id))->toBeNull();
    $buyer->forceFill(['email' => $contact->email])->save();
    expect($read->find($buyer, $org->id, $order->id))->not->toBeNull();
    $other = commerceBuyerAccount($org, $actor, 'Different client');
    $previousAccount = $contact->account_id;
    $contact->forceFill(['account_id' => $other->id])->save();
    expect($read->find($buyer, $org->id, $order->id))->toBeNull();
    $contact->forceFill(['account_id' => $previousAccount])->save();
    expect($read->find($buyer, $org->id, $order->id))->not->toBeNull();
    $claims->revokeBinding($org, $actor, $order->id, $binding->bindingId);
    $claims->revokeBinding($org, $actor, $order->id, $binding->bindingId);
    expect($read->find($buyer, $org->id, $order->id))->toBeNull()
        ->and(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'commerce.buyer_binding.revoked')->count())->toBe(1);
    $buyer->delete();
    expect(CommerceBuyerBinding::findOrFail($binding->bindingId)->user_id)->toBeNull()
        ->and(CommerceBuyerClaim::findOrFail($proof->id)->target_user_id)->toBeNull();
    $replacement = User::factory()->create(['email' => $contact->email]);
    expect($read->find($replacement, $org->id, $order->id))->toBeNull();
    expect(fn () => $claims->prepare($org, $actor, $order->id, $contact->id, true))->toThrow(ValidationException::class);
});

it('retains a deleted buyer binding without automatically transferring it to a replacement mailbox account', function () {
    [$org, $actor, , $contact, $order] = commerceBuyerFixture('buyer-deleted');
    $claims = app(CommerceBuyerClaims::class);
    $proof = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    $buyer = User::where('email', $contact->email)->sole();
    $buyer->forceFill(['email_verified_at' => now()])->save();
    $binding = $claims->accept($org, $buyer, $order->id, $proof->id, hash('sha256', $proof->token()));
    $source = app(AcceptedOrders::class);
    app()->instance(AcceptedOrders::class, new NullAcceptedOrders);
    expect(app(BuyerOrderAccess::class)->find($buyer, $org->id, $order->id))->toBeNull();
    app()->instance(AcceptedOrders::class, $source);
    $buyer->delete();
    expect(CommerceBuyerBinding::findOrFail($binding->bindingId)->user_id)->toBeNull()
        ->and(CommerceBuyerBinding::findOrFail($binding->bindingId)->revoked_at)->toBeNull();
    $replacement = User::factory()->create(['email' => $contact->email]);
    expect(app(BuyerOrderAccess::class)->find($replacement, $org->id, $order->id))->toBeNull();
});

it('refuses a pending claim when the issuing staff authority is no longer current', function () {
    [$org, $actor, , $contact, $order] = commerceBuyerFixture('buyer-issuer');
    $claims = app(CommerceBuyerClaims::class);
    $proof = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    $buyer = User::where('email', $contact->email)->sole();
    $buyer->forceFill(['email_verified_at' => now()])->save();
    $actor->forceFill(['status' => 'inactive'])->save();
    expect(fn () => $claims->accept($org, $buyer, $order->id, $proof->id, hash('sha256', $proof->token())))->toThrow(HttpException::class);
    expect(CommerceBuyerBinding::count())->toBe(0);
});

it('delegates buyer claim preparation and revocation independently', function () {
    [$org, $owner, , $contact, $order] = commerceBuyerFixture('buyer-claim-resource');
    $role = Role::create(['organization_id' => $org->id, 'code' => 'buyer_claim_operator', 'title' => 'Buyer claim operator']);
    $user = User::factory()->create();
    $actor = app(OrganizationProvisioning::class)->addMember($org, $user, $user->name, $role->code, $owner);
    $assign = function (array $codes) use ($org, $role): void {
        $role->permissions()->sync(Permission::where('organization_id', $org->id)->whereIn('code', $codes)->pluck('id')->mapWithKeys(fn ($id) => [$id => ['organization_id' => $org->id]])->all());
    };
    $claims = app(CommerceBuyerClaims::class);
    $assign(['sales.orders.view', 'sales.contacts.view']);
    expect(fn () => $claims->prepare($org, $actor, $order->id, $contact->id, true))->toThrow(AuthorizationException::class);
    $assign(['sales.orders.view', 'sales.contacts.view', 'access.client_purchase_claims.issue']);
    $proof = $claims->prepare($org, $actor, $order->id, $contact->id, true);
    expect(fn () => $claims->revokeClaim($org, $actor, $order->id, $proof->id))->toThrow(AuthorizationException::class);
    $buyer = User::where('email', $contact->email)->sole();
    $buyer->forceFill(['email_verified_at' => now()])->save();
    $binding = $claims->accept($org, $buyer, $order->id, $proof->id, hash('sha256', $proof->token()));
    expect(fn () => $claims->revokeBinding($org, $actor, $order->id, $binding->bindingId))->toThrow(AuthorizationException::class);
    $assign(['sales.orders.view', 'access.client_purchase_claims.revoke_binding']);
    $claims->revokeBinding($org, $actor, $order->id, $binding->bindingId);
    expect(app(BuyerOrderAccess::class)->find($buyer, $org->id, $order->id))->toBeNull();
});

/** @return array{Organization,Membership,Account,Contact,SalesOrder} */
function commerceBuyerFixture(string $slug): array
{
    $actorUser = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($actorUser, 'Buyer proof test', $slug, 'XOF');
    $actor = Membership::where('organization_id', $org->id)->where('user_id', $actorUser->id)->sole();
    $account = commerceBuyerAccount($org, $actor, 'Buyer company');
    $contact = commerceBuyerContact($org, $actor, $account, $slug.'@example.test');
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'price' => 1000, 'en' => ['title' => 'Test service'], 'fr' => ['title' => 'Service test']], 'publish');
    $seller = app(LegalEntities::class)->primary($org->id);
    $terms = ['mode' => 'fixed_request', 'fulfilment' => 'service', 'seller_id' => $seller?->id, 'currency' => 'XOF', 'minor_units' => 0, 'net' => '1000', 'tax_rate' => '0', 'tax_policy' => 'Synthetic test only', 'terms_version' => 'test-v1', 'terms_en' => 'Test terms', 'terms_fr' => 'Conditions test', 'scope_en' => 'Test scope', 'scope_fr' => 'Périmètre test', 'effective_from' => now()->subDay()->toDateString(), 'effective_to' => now()->addYear()->toDateString()];
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, $terms, null);
    $approved = app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $order = app(RequestOrder::class)->handle($org, $actor, $account->id, str_replace('_', '-', $offer->code), 'XOF', $approved->id, (string) Str::uuid());
    $confirmed = app(ReviewOrder::class)->confirm($org, $actor, $order, $order->revision);
    $accepted = app(ReviewOrder::class)->accept($org, $actor, $confirmed, $confirmed->revision, now()->toDateString(), 'Synthetic customer acceptance evidence');

    return [$org, $actor, $account, $contact, $accepted];
}

function commerceBuyerAccount(Organization $org, Membership $actor, string $name): Account
{
    return app(CreateAccount::class)->handle($org, $actor, ['name' => $name, 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
}

function commerceBuyerContact(Organization $org, Membership $actor, Account $account, string $email): Contact
{
    return app(CreateContact::class)->handle($org, $actor, ['account_id' => $account->id, 'name' => 'Synthetic buyer', 'email' => $email, 'phone' => null, 'job_title' => null, 'consented' => false]);
}

it('refuses migration rollback of retained buyer proof even before redemption', function () {
    [$org, $actor, , $contact, $order] = commerceBuyerFixture('buyer-retention');
    $proof = app(CommerceBuyerClaims::class)->prepare($org, $actor, $order->id, $contact->id, true);
    $migration = require base_path('Modules/Portal/database/migrations/2026_12_25_044500_create_commerce_buyer_claims.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Retained commerce buyer proof or binding history');
    expect(CommerceBuyerClaim::whereKey($proof->id)->exists())->toBeTrue();
    $buyer = User::where('email', $contact->email)->sole();
    $buyer->forceFill(['email_verified_at' => now()])->save();
    $binding = app(CommerceBuyerClaims::class)->accept($org, $buyer, $order->id, $proof->id, hash('sha256', $proof->token()));
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Retained commerce buyer proof or binding history');
    expect(CommerceBuyerBinding::whereKey($binding->bindingId)->exists())->toBeTrue();
});

it('allows reversible empty buyer schema only', function () {
    $migration = require base_path('Modules/Portal/database/migrations/2026_12_25_044500_create_commerce_buyer_claims.php');
    $migration->down();
    expect(Schema::hasTable('commerce_buyer_claims'))->toBeFalse()
        ->and(Schema::hasTable('commerce_buyer_bindings'))->toBeFalse();
    $migration->up();
    expect(Schema::hasTable('commerce_buyer_claims'))->toBeTrue()
        ->and(Schema::hasTable('commerce_buyer_bindings'))->toBeTrue();
});
