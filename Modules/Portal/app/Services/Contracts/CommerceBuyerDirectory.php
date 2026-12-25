<?php

namespace Modules\Portal\Services\Contracts;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\VerifiedBuyerOrder;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedTrainingOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Portal\Models\CommerceBuyerBinding;
use Modules\Portal\Models\CommerceBuyerClaim;
use Modules\Portal\Services\Commerce\BuyerIdentityWitness;

final class CommerceBuyerDirectory implements BuyerOrderAccess
{
    public function __construct(
        private readonly BuyerIdentityWitness $witness,
        private readonly AcceptedOrders $orders,
        private readonly AcceptedDigitalOrders $digitalOrders,
        private readonly VerifiedCommerceIntents $intents,
        private readonly AcceptedTrainingOrders $trainingOrders,
        private readonly VerifiedTrainingCheckoutConsents $trainingConsents,
    ) {}

    public function find(User $buyer, int $organizationId, int $orderId): ?VerifiedBuyerOrder
    {
        // Historical fixed staff-claim read stays unchanged; digital checkout has its own canonical intent proof.
        return $this->fixed($buyer, $organizationId, $orderId, false);
    }

    public function lockForCheckout(User $buyer, int $organizationId, int $orderId): ?CheckoutBuyerWitness
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Checkout buyer proof requires an open caller transaction.');
        }
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }
        $org = Organization::query()->whereKey($organizationId)->lockForUpdate()->first();
        $order = $org === null ? null : $this->orders->find($organizationId, $orderId);
        if ($org === null || $order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId || $order->lineId < 1 || $order->accountId < 1) {
            return null;
        }
        if ($order->origin === 'fixed_request') {
            $fixed = $this->fixed($buyer, $organizationId, $orderId, true);
            if ($fixed === null || $fixed->organizationId !== $organizationId || $fixed->orderId !== $orderId || $fixed->lineId !== $order->lineId
                || $fixed->accountId !== $order->accountId || $fixed->userId !== $buyer->id || $fixed->bindingId < 1) {
                return null;
            }

            return new CheckoutBuyerWitness($organizationId, $orderId, $order->lineId, $order->accountId, $buyer->id, 'fixed_request', 'fixed_binding', (string) $fixed->bindingId);
        }
        if ($order->origin === 'training') {
            $training = $this->trainingOrders->find($organizationId, $orderId);
            $consent = $this->trainingConsents->consumed($org, $buyer, $orderId);
            if ($training === null || $consent === null || get_object_vars($training->order) !== get_object_vars($order) || $training->buyerUserId !== $buyer->id
                || $consent->orderId !== $orderId || $consent->intentId !== $training->intentId || ! hash_equals($consent->digest, $training->digest)) {
                return null;
            }

            return new CheckoutBuyerWitness($organizationId, $orderId, $order->lineId, $order->accountId, $buyer->id, 'training', 'training_intent', $training->intentId);
        }
        if ($order->origin !== 'digital') {
            return null;
        }
        $digital = $this->digitalOrders->find($organizationId, $orderId);
        if ($digital === null || get_object_vars($digital->order) !== get_object_vars($order) || $digital->buyerUserId !== $buyer->id) {
            return null;
        }
        // Current verified email epoch/nonmember, locked canonical consumed intent; never consume or re-price again.
        $intent = $this->intents->lock($org, $buyer, $digital->intentId);
        if ($intent === null || $intent->organizationId !== $organizationId || $intent->buyerUserId !== $buyer->id || $intent->intentId !== $digital->intentId
            || $intent->consumedOrderId !== $orderId || ! hash_equals($intent->snapshotDigest, $digital->snapshotDigest)
            || $intent->offerCode !== str_replace('_', '-', $order->offerCode) || $intent->purchasePolicyId !== $order->purchasePolicyId
            || $intent->publicationHash !== $order->publicationHash || $intent->sellerId !== $order->sellerId || $intent->currency !== $order->currency
            || $intent->minorUnits !== $order->minorUnits || $intent->total !== $order->total) {
            return null;
        }

        return new CheckoutBuyerWitness($organizationId, $orderId, $order->lineId, $order->accountId, $buyer->id, 'digital', 'digital_intent', $digital->intentId);
    }

    private function fixed(User $buyer, int $organizationId, int $orderId, bool $lock): ?VerifiedBuyerOrder
    {
        $users = User::query()->whereKey($buyer->id);
        $recipient = ($lock ? $users->lockForUpdate() : $users)->first();
        if (! $recipient instanceof User || ! $recipient->hasVerifiedEmail()) {
            return null;
        }
        $bindings = CommerceBuyerBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->where('user_id', $recipient->id)->whereNull('revoked_at');
        $binding = ($lock ? $bindings->lockForUpdate() : $bindings)->first();
        if (! $binding instanceof CommerceBuyerBinding) {
            return null;
        }
        $claims = CommerceBuyerClaim::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->where('target_user_id', $recipient->id)->whereNull('revoked_at')->whereNotNull('redeemed_at')->whereKey($binding->claim_id);
        $claim = ($lock ? $claims->lockForUpdate() : $claims)->first();
        if (! $claim instanceof CommerceBuyerClaim || $claim->redeemed_at === null || $claim->redeemed_at->lt($claim->issued_at) || $claim->redeemed_at->gte($claim->expires_at) || $claim->redeemed_at->gt(now()) || ! $claim->redeemed_at->eq($binding->verified_at)) {
            return null;
        }
        $order = $this->witness->matches($recipient, $claim, $lock);

        return $order === null ? null : BuyerIdentityWitness::describe($binding, $order, $recipient);
    }
}
