<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\ReviewedEntitlementWindow;
use App\Contracts\Sales\AcceptedDigitalOrders;
use Modules\Catalogue\Models\OfferPurchasePolicy;

/** Exact historical approved access policy, never current price or payment. */
final class ApprovedEntitlementWindows implements EntitlementWindowAuthority
{
    public function __construct(private readonly AcceptedDigitalOrders $orders) {}

    public function find(int $organizationId, int $orderId, int $lineId): ?ReviewedEntitlementWindow
    {
        $accepted = $this->orders->find($organizationId, $orderId);
        if ($accepted === null || $accepted->accessWindow === null || $accepted->order->organizationId !== $organizationId
            || $accepted->order->orderId !== $orderId || $accepted->order->lineId !== $lineId) {
            return null;
        }
        $order = $accepted->order;
        $policy = OfferPurchasePolicy::query()->where('organization_id', $organizationId)->whereKey($order->purchasePolicyId)
            ->where('mode', PurchaseMode::Digital->value)->where('status', 'approved')->first();
        $kind = FulfilmentKind::tryFrom($order->fulfilment);
        if ($policy === null || $kind === null || $policy->fulfilment !== $kind || $policy->publication_hash !== $order->publicationHash) {
            return null;
        }
        $window = DigitalAccessWindow::read($policy->terms['reviewed_access_window'] ?? null, $kind, $accepted->durationDays);
        if ($window === null || $window->facts() !== $accepted->accessWindow->facts()) {
            return null;
        }
        $digest = hash('sha256', json_encode(['elcomware-reviewed-access-v1', $organizationId, $order->purchasePolicyId, $accepted->snapshotDigest,
            $window->startBasis, $window->durationDays, $window->nonExpiring], JSON_THROW_ON_ERROR));

        return new ReviewedEntitlementWindow($organizationId, $orderId, $lineId, $order->purchasePolicyId, $accepted->snapshotDigest,
            'purchase-policy-v2:'.$policy->id, $digest, $window->startBasis, $window->durationDays, $window->nonExpiring);
    }
}
