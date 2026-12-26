<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\VerifiedBuyerOrder;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\InvitedIdentity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Models\CommerceBuyerBinding;
use Modules\Portal\Models\CommerceBuyerClaim;
use Modules\Portal\Services\Commerce\BuyerIdentityWitness;
use Modules\Portal\Services\Commerce\PreparedBuyerClaim;

/** Internal buyer identity preparation only. No public route, notification, order or entitlement write. */
final class CommerceBuyerClaims
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit, private readonly BuyerIdentityWitness $witness, private readonly InvitedIdentity $identities) {}

    public function prepare(Organization $organization, Membership $actor, int $orderId, int $contactId, mixed $buyerContactReviewed): PreparedBuyerClaim
    {
        return DB::transaction(function () use ($organization, $actor, $orderId, $contactId, $buyerContactReviewed): PreparedBuyerClaim {
            $issuer = $this->lockIssuer($organization, $actor, 'issue');
            $this->lockSeller($organization);
            if ($buyerContactReviewed !== true || $this->hasBinding($organization->id, $orderId)) {
                throw self::unavailable();
            }
            $source = $this->witness->contact($organization->id, $orderId, $contactId, true);
            if ($source === null) {
                throw self::unavailable();
            }
            $recipient = $this->identities->resolve($source['email'], $source['contact']->name);
            $recipient = User::query()->lockForUpdate()->findOrFail($recipient->id);
            if (BuyerIdentityWitness::normalize($recipient->email) !== $source['email'] || ! $this->witness->external($recipient, $organization->id)) {
                throw self::unavailable();
            }
            $pending = CommerceBuyerClaim::query()->where('organization_id', $organization->id)->where('order_id', $orderId)->whereNull('redeemed_at')->whereNull('revoked_at')->lockForUpdate()->first();
            if ($pending instanceof CommerceBuyerClaim) {
                $this->revokePending($organization, $issuer, $pending);
            }
            $secret = bin2hex(random_bytes(32));
            $issued = now();
            $claim = CommerceBuyerClaim::create([
                'organization_id' => $organization->id, 'order_id' => $orderId, 'contact_id' => $contactId, 'account_id' => $source['order']->accountId,
                'target_user_id' => $recipient->id, 'email_fingerprint' => BuyerIdentityWitness::emailFingerprint($source['email']), 'token_hash' => hash('sha256', $secret),
                'issued_by' => $issuer->id, 'issued_at' => $issued, 'expires_at' => $issued->copy()->addHours(48),
            ]);
            $this->audit->record($organization, $issuer, 'commerce.buyer_claim.prepared', 'commerce_buyer_claim', $claim->id, ['order_id' => $orderId, 'contact_id' => $contactId]);

            return new PreparedBuyerClaim($claim->id, $secret, $claim->expires_at->toIso8601String());
        });
    }

    /** The future GET captures only a hash in an authenticated session. A verified claimant must explicitly POST. */
    public function accept(Organization $organization, User $recipient, int $orderId, int $claimId, #[\SensitiveParameter] string $fingerprint): VerifiedBuyerOrder
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $fingerprint) === 1, 404);
        $observed = $this->claim($organization, $orderId, $claimId, false);
        abort_unless($observed->target_user_id === $recipient->id && $observed->isPending() && hash_equals($observed->token_hash, $fingerprint), 404);

        return DB::transaction(function () use ($organization, $recipient, $orderId, $claimId, $fingerprint, $observed): VerifiedBuyerOrder {
            $issuer = Membership::query()->where('organization_id', $organization->id)->find($observed->issued_by);
            abort_unless($issuer instanceof Membership, 404);
            try {
                $issuer = $this->lockIssuer($organization, $issuer, 'issue');
            } catch (AuthorizationException) {
                abort(404);
            }
            $this->lockSeller($organization);
            $claim = $this->claim($organization, $orderId, $claimId, true);
            $buyer = User::query()->lockForUpdate()->find($recipient->id);
            abort_unless($buyer instanceof User && $claim->issued_by === $issuer->id && $claim->isPending() && hash_equals($claim->token_hash, $fingerprint) && ! $this->hasBinding($organization->id, $orderId), 404);
            $order = $this->witness->matches($buyer, $claim, true);
            abort_unless($order !== null, 404);
            $now = now();
            abort_unless($claim->expires_at->gt($now), 404);
            $claim->forceFill(['redeemed_at' => $now])->save();
            $binding = CommerceBuyerBinding::create(['organization_id' => $organization->id, 'order_id' => $orderId, 'claim_id' => $claim->id, 'user_id' => $buyer->id, 'verified_at' => $now]);
            $this->audit->record($organization, null, 'commerce.buyer_claim.accepted', 'commerce_buyer_claim', $claim->id, ['order_id' => $orderId, 'binding_id' => $binding->id, 'buyer_user_id' => $buyer->id]);

            return BuyerIdentityWitness::describe($binding, $order, $buyer);
        });
    }

    public function revokeClaim(Organization $organization, Membership $actor, int $orderId, int $claimId): void
    {
        DB::transaction(function () use ($organization, $actor, $orderId, $claimId): void {
            $issuer = $this->lockIssuer($organization, $actor, 'revoke');
            $this->lockSeller($organization);
            $claim = $this->claim($organization, $orderId, $claimId, true);
            if ($claim->redeemed_at !== null) {
                throw self::unavailable();
            }
            if ($claim->revoked_at === null) {
                $this->revokePending($organization, $issuer, $claim);
            }
        });
    }

    public function revokeBinding(Organization $organization, Membership $actor, int $orderId, int $bindingId): void
    {
        DB::transaction(function () use ($organization, $actor, $orderId, $bindingId): void {
            $issuer = $this->lockIssuer($organization, $actor, 'revoke_binding');
            $this->lockSeller($organization);
            $binding = CommerceBuyerBinding::query()->where('organization_id', $organization->id)->where('order_id', $orderId)->lockForUpdate()->findOrFail($bindingId);
            if ($binding->revoked_at === null) {
                $binding->forceFill(['revoked_at' => now(), 'revoked_by' => $issuer->id])->save();
                $this->audit->record($organization, $issuer, 'commerce.buyer_binding.revoked', 'commerce_buyer_binding', $binding->id, ['order_id' => $orderId]);
            }
        });
    }

    private function revokePending(Organization $organization, Membership $issuer, CommerceBuyerClaim $claim): void
    {
        $claim->forceFill(['revoked_at' => now(), 'revoked_by' => $issuer->id])->save();
        $this->audit->record($organization, $issuer, 'commerce.buyer_claim.revoked', 'commerce_buyer_claim', $claim->id, ['order_id' => $claim->order_id]);
    }

    private function claim(Organization $organization, int $orderId, int $claimId, bool $lock): CommerceBuyerClaim
    {
        return CommerceBuyerClaim::query()->where('organization_id', $organization->id)->where('order_id', $orderId)->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($claimId);
    }

    private function lockIssuer(Organization $organization, Membership $actor, string $operation): Membership
    {
        $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.orders.view');
        if ($operation === 'issue') {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.contacts.view');
        }

        return $this->access->lockGlobalPermission($organization, $actor, 'access.client_purchase_claims.'.$operation);
    }

    private function lockSeller(Organization $organization): void
    {
        // Serialize claim decisions even when an order has no claim row yet. No network I/O under the lock.
        // Accepted C1 snapshots cannot be cancelled or rewritten; current contacts are separately locked.
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
    }

    private function hasBinding(int $organizationId, int $orderId): bool
    {
        return CommerceBuyerBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->exists();
    }

    private static function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['buyer' => __('commerce-buyer.unavailable')]);
    }
}
