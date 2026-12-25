<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;

/** Digital orders require independently reviewed access terms and current supported fulfilment before a new charge. */
final class CheckoutDigitalPreflight
{
    public function __construct(private readonly AcceptedDigitalOrders $orders, private readonly EntitlementWindowAuthority $windows, private readonly DigitalCapabilities $capabilities) {}

    /** @return array{digital_snapshot_digest:?string,digital_window_digest:?string}|null */
    public function resolve(AcceptedOrderSnapshot $order, CheckoutBuyerWitness $buyer): ?array
    {
        if ($order->origin === 'fixed_request') {
            return $order->fulfilment === 'service' ? ['digital_snapshot_digest' => null, 'digital_window_digest' => null] : null;
        }
        if ($order->origin !== 'digital') {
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
        // File releases need trusted full-byte readiness outside this transaction. Metadata alone cannot establish physical availability.
        if (in_array($kind, [FulfilmentKind::Software, FulfilmentKind::Template], true)) {
            return null;
        }
        $pinned = $accepted->capability;
        if ($accepted->release !== null || $pinned === null || $pinned->kind !== $kind) {
            return null;
        }
        $current = $this->capabilities->find($order->organizationId, $kind, $pinned->key, $pinned->version);
        if ($current === null || $current != $pinned) {
            return null;
        }
        $supported = match ($kind) {
            FulfilmentKind::Premium => $accepted->durationDays !== null && $current->maxDurationDays !== null && $accepted->durationDays > 0
                && $accepted->durationDays <= $current->maxDurationDays && $accepted->generationQuota === null && $accepted->outputFormat === null,
            FulfilmentKind::Generation => $accepted->durationDays === null && $accepted->generationQuota === 1 && $accepted->outputFormat !== null
                && in_array($accepted->outputFormat, $current->formats, true),
            default => false,
        };

        return $supported ? ['digital_snapshot_digest' => $window->snapshotDigest, 'digital_window_digest' => $window->policyDigest] : null;
    }
}
