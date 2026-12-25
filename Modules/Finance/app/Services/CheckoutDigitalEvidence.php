<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;

/** Exact accepted digital line and reviewed immutable v2 access policy, without storage I/O. */
final class CheckoutDigitalEvidence
{
    public function __construct(private readonly AcceptedDigitalOrders $orders, private readonly EntitlementWindowAuthority $windows) {}

    public function resolve(AcceptedOrderSnapshot $order, CheckoutBuyerWitness $buyer): ?ReviewedCheckoutDigitalOrder
    {
        if ($order->origin !== 'digital' || $buyer->origin !== 'digital' || $buyer->proofKind !== 'digital_intent'
            || $buyer->organizationId !== $order->organizationId || $buyer->orderId !== $order->orderId || $buyer->lineId !== $order->lineId || $buyer->accountId !== $order->accountId) {
            return null;
        }
        $accepted = $this->orders->find($order->organizationId, $order->orderId);
        $window = $this->windows->find($order->organizationId, $order->orderId, $order->lineId);
        $kind = FulfilmentKind::tryFrom($order->fulfilment);
        if ($accepted === null || $kind === null || $accepted->order != $order || $accepted->buyerUserId !== $buyer->buyerUserId || $accepted->intentId !== $buyer->proofReference
            || $accepted->accessWindow === null || ! $accepted->accessWindow->validFor($kind, $accepted->durationDays)
            || $window === null || $window->organizationId !== $order->organizationId || $window->orderId !== $order->orderId || $window->lineId !== $order->lineId
            || $window->purchasePolicyId !== $order->purchasePolicyId || $window->snapshotDigest !== $accepted->snapshotDigest
            || $window->policyVersion !== 'purchase-policy-v2:'.$order->purchasePolicyId || preg_match('/\A[a-f0-9]{64}\z/', $window->policyDigest) !== 1
            || preg_match('/\A[a-f0-9]{64}\z/', $window->snapshotDigest) !== 1
            || $window->startBasis !== $accepted->accessWindow->startBasis || $window->durationDays !== $accepted->accessWindow->durationDays || $window->nonExpiring !== $accepted->accessWindow->nonExpiring) {
            return null;
        }

        return new ReviewedCheckoutDigitalOrder($accepted, $window, $kind);
    }
}
