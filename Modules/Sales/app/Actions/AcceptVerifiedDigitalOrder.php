<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Commerce\VerifiedCommerceIntent;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\SalesCommerceBuyer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\DigitalOrderPin;
use Modules\Sales\Services\OrderLineFields;

/** Authenticated buyer's exact verified intent; no login/signup, payment or entitlement issuance. */
final class AcceptVerifiedDigitalOrder implements DigitalOrderAcceptance
{
    public function __construct(
        private readonly VerifiedCommerceIntents $intents,
        private readonly PreparedDigitalOffers $offers,
        private readonly AcceptedDigitalOrders $accepted,
        private readonly ReferenceNumbers $numbers,
        private readonly AuditTrail $audit,
    ) {}

    public function available(): bool
    {
        return true;
    }

    public function accept(Organization $organization, User $buyer, string $intentId): ?AcceptedDigitalOrderSnapshot
    {
        if (Auth::guard('web')->id() !== $buyer->id || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $intentId) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $intentId): ?AcceptedDigitalOrderSnapshot {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $current = User::query()->whereKey($buyer->id)->lockForUpdate()->first();
            if ($current === null || ! $current->hasVerifiedEmail() || $current->email_verified_at === null || $current->email_verified_at->gt(now())
                || Membership::query()->where('organization_id', $organization->id)->where('user_id', $current->id)->exists()) {
                return null;
            }
            $fingerprint = VerifiedEmailFingerprint::for($current->email);
            $intent = $this->intents->lock($organization, $current, $intentId);
            if ($fingerprint === null || $intent === null || $intent->intentId !== $intentId || $intent->buyerUserId !== $current->id
                || $intent->organizationId !== $organization->id || ! hash_equals($intent->emailFingerprint, $fingerprint)) {
                return null;
            }
            $existing = SalesOrder::query()->where('organization_id', $organization->id)->where('request_id', $intentId)->first();
            if ($existing !== null || $intent->consumedOrderId !== null) {
                if ($existing === null || $intent->consumedOrderId !== $existing->id || $existing->origin !== 'digital'
                    || $existing->buyer_email_fingerprint === null || ! hash_equals($existing->buyer_email_fingerprint, $fingerprint)) {
                    return null;
                }
                $prior = $this->accepted->find($organization->id, $existing->id);

                return $prior !== null && $prior->buyerUserId === $current->id && $prior->intentId === $intentId
                    && hash_equals($prior->snapshotDigest, $intent->snapshotDigest) ? $prior : null;
            }
            $acceptedAt = CarbonImmutable::parse($intent->acceptedAt);
            if ($acceptedAt->gt(now()) || CarbonImmutable::parse($intent->expiresAt)->lte(now())) {
                return null;
            }
            $on = today()->toDateString();
            $prepared = $this->offers->lock($organization->id, $intent->offerCode, $intent->currency, $on);
            if ($prepared === null || $prepared->accessWindow === null || ! $prepared->accessWindow->validFor($prepared->purchase->fulfilment, $prepared->durationDays) || ! self::matches($prepared, $intent)) {
                return null;
            }
            $association = $this->buyerAccount($organization, $current);
            if ($association === null) {
                return null;
            }
            $purchase = $prepared->purchase;
            $order = SalesOrder::query()->create([
                'organization_id' => $organization->id, 'origin' => PurchaseMode::Digital->value,
                'account_id' => $association->account_id, 'commerce_buyer_id' => $association->id, 'buyer_email_fingerprint' => $fingerprint,
                'seller_id' => $purchase->sellerId, 'reference' => $this->numbers->next($organization->id, 'sales_order', $on),
                'request_id' => $intentId, 'request_hash' => $intent->snapshotDigest, 'currency' => $purchase->currency,
                'minor_units' => $purchase->minorUnits, 'net' => $purchase->net, 'tax' => $purchase->tax, 'total' => $purchase->total,
                'status' => 'accepted', 'revision' => 1, 'accepted_at' => $acceptedAt, 'buyer_accepted_on' => $acceptedAt->toDateString(),
                'acceptance_reference' => $intentId,
            ]);
            SalesOrderLine::query()->create([
                'organization_id' => $organization->id, 'sales_order_id' => $order->id,
                ...OrderLineFields::from($purchase), 'digital_delivery' => DigitalOrderPin::store($prepared),
            ]);
            // Commit neither the contact/account nor the order if the authoritative intent cannot be marked consumed.
            $accepted = $this->accepted->find($organization->id, $order->id);
            if ($accepted === null || ! $this->intents->markConsumed($organization, $current, $intentId, $order->id, $intent->snapshotDigest)) {
                throw ValidationException::withMessages(['intent' => __('commerce-intent.unavailable')]);
            }
            $this->audit->record($organization, null, 'sales.order.digital_accepted', 'sales_order', $order->id, [
                'buyer_user_id' => $current->id, 'policy_id' => $purchase->id,
            ]);

            return $accepted;
        });
    }

    private static function matches(PreparedDigitalOffer $prepared, VerifiedCommerceIntent $intent): bool
    {
        $p = $prepared->purchase;
        $total = $p->total;

        return $p->organizationId === $intent->organizationId && $p->mode === PurchaseMode::Digital
            && $p->id === $intent->purchasePolicyId && $p->offerCode === $intent->offerCode
            && $p->publicationHash === $intent->publicationHash && $p->sellerId === $intent->sellerId
            && $p->currency === $intent->currency && $p->minorUnits === $intent->minorUnits
            && is_numeric($total) && bccomp($total, '0', 4) > 0 && $total === $intent->total
            && hash_equals($prepared->intentFingerprint(), $intent->snapshotDigest);
    }

    private function buyerAccount(Organization $organization, User $buyer): ?SalesCommerceBuyer
    {
        $association = SalesCommerceBuyer::query()->where('organization_id', $organization->id)->where('user_id', $buyer->id)->lockForUpdate()->first();
        if ($association !== null) {
            $account = Account::query()->where('organization_id', $organization->id)->lockForUpdate()->find($association->account_id);
            $contact = Contact::query()->where('organization_id', $organization->id)->where('account_id', $association->account_id)->lockForUpdate()->find($association->contact_id);
            if ($account === null || $account->status !== 'active' || $account->kind !== 'client' || $contact === null) {
                return null;
            }
            if ($contact->email !== $buyer->email) {
                $contact->forceFill(['email' => $buyer->email])->save();
            }

            return $association;
        }

        // Never find or link existing CRM contact by email. Current verified consent starts a dedicated association.
        $name = trim($buyer->name);
        if ($name === '') {
            return null;
        }
        $account = Account::query()->create(['organization_id' => $organization->id, 'name' => mb_substr($name, 0, 180), 'kind' => 'client', 'status' => 'active']);
        $contact = Contact::query()->create(['organization_id' => $organization->id, 'account_id' => $account->id, 'name' => mb_substr($name, 0, 160), 'email' => $buyer->email]);

        return SalesCommerceBuyer::query()->create(['organization_id' => $organization->id, 'user_id' => $buyer->id, 'account_id' => $account->id, 'contact_id' => $contact->id]);
    }
}
