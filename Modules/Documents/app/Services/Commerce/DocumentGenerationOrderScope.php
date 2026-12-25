<?php

namespace Modules\Documents\Services\Commerce;

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Exact accepted scope for payload preparation, not settlement or generation dispatch. */
final class DocumentGenerationOrderScope
{
    public function __construct(private readonly AcceptedDigitalOrders $orders, private readonly VerifiedCommerceIntents $intents, private readonly EntitlementWindowAuthority $windows, private readonly DocumentGenerationRegistry $registry) {}

    public function lock(Organization $organization, User $buyer, int $orderId): ?AcceptedDigitalOrderSnapshot
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document generation payload scope requires caller transaction.');
        }
        if (Auth::guard('web')->id() !== $buyer->id || $orderId < 1 || Organization::query()->whereKey($organization->id)->lockForUpdate()->first() === null) {
            return null;
        }
        $current = User::query()->whereKey($buyer->id)->lockForUpdate()->first();
        $accepted = $this->orders->find($organization->id, $orderId);
        if ($current === null || ! $current->hasVerifiedEmail() || $accepted === null || $accepted->buyerUserId !== $buyer->id
            || $accepted->order->organizationId !== $organization->id || $accepted->order->orderId !== $orderId || $accepted->order->origin !== 'digital'
            || $accepted->order->fulfilment !== FulfilmentKind::Generation->value || $accepted->generationQuota !== 1 || $accepted->release !== null
            || $accepted->outputFormat !== 'html' || $accepted->capability === null || $accepted->accessWindow === null || ! $accepted->accessWindow->validFor(FulfilmentKind::Generation, $accepted->durationDays)) {
            return null;
        }
        $capability = $this->registry->find($organization->id, FulfilmentKind::Generation, $accepted->capability->key, $accepted->capability->version);
        $window = $this->windows->find($organization->id, $orderId, $accepted->order->lineId);
        if ($capability === null || get_object_vars($accepted->capability) !== get_object_vars($capability)
            || $window === null || $window->organizationId !== $organization->id || $window->orderId !== $orderId
            || $window->lineId !== $accepted->order->lineId || $window->purchasePolicyId !== $accepted->order->purchasePolicyId
            || ! hash_equals($accepted->snapshotDigest, $window->snapshotDigest) || $window->startBasis !== $accepted->accessWindow->startBasis
            || $window->durationDays !== $accepted->accessWindow->durationDays || $window->nonExpiring !== $accepted->accessWindow->nonExpiring) {
            return null;
        }
        $intent = $this->intents->lock($organization, $current, $accepted->intentId);
        if ($intent === null || $intent->organizationId !== $organization->id || $intent->buyerUserId !== $buyer->id || $intent->intentId !== $accepted->intentId
            || $intent->consumedOrderId !== $orderId || ! hash_equals($accepted->snapshotDigest, $intent->snapshotDigest)
            || $intent->purchasePolicyId !== $accepted->order->purchasePolicyId || $intent->currency !== $accepted->order->currency
            || $intent->total !== $accepted->order->total || $intent->offerCode !== $accepted->order->offerCode
            || $intent->publicationHash !== $accepted->order->publicationHash || $intent->sellerId !== $accepted->order->sellerId
            || $intent->minorUnits !== $accepted->order->minorUnits) {
            return null;
        }

        return $accepted;
    }
}
