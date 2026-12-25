<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Learning\TrainingCheckoutSeatAuthority;
use App\Contracts\Learning\TrainingCheckoutSeatEvidence;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Contracts\Sales\AcceptedTrainingOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Exact native training order and active seat proof, not a digital release or payment. */
final readonly class CheckoutTrainingEvidence
{
    public function __construct(private AcceptedTrainingOrders $orders, private TrainingCheckoutSeatAuthority $seats) {}

    public function resolve(AcceptedOrderSnapshot $order, CheckoutBuyerWitness $buyer): ?TrainingCheckoutSeatEvidence
    {
        if (DB::transactionLevel() < 1 || DB::getDriverName() !== 'pgsql'
            || $order->origin !== 'training' || $order->fulfilment !== 'service'
            || $buyer->origin !== 'training' || $buyer->proofKind !== 'training_intent'
            || $buyer->organizationId !== $order->organizationId || $buyer->orderId !== $order->orderId
            || $buyer->lineId !== $order->lineId || $buyer->accountId !== $order->accountId) {
            return null;
        }
        $org = Organization::query()->whereKey($order->organizationId)->lockForUpdate()->first();
        if ($org === null) {
            return null;
        }
        $accepted = $this->orders->find($org->id, $order->orderId);
        if ($accepted === null || $accepted->order != $order || $accepted->buyerUserId !== $buyer->buyerUserId || $accepted->intentId !== $buyer->proofReference) {
            return null;
        }
        $user = User::query()->whereKey($buyer->buyerUserId)->first();
        $evidence = $user === null ? null : $this->seats->lock($org, $user, $order);

        return $evidence !== null && $evidence->organizationId === $org->id && $evidence->orderId === $order->orderId
            && $evidence->lineId === $order->lineId && hash_equals($accepted->digest, $evidence->consentDigest) && preg_match('/\A[a-f0-9]{64}\z/', $evidence->digest) === 1 ? $evidence : null;
    }
}
