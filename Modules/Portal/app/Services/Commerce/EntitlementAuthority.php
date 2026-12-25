<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\ReviewedEntitlementWindow;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Portal\Services\Commerce\Lifecycle\EntitlementWindow;

/** Current exact independent prerequisites. Null is denial, never zero or paid. */
final class EntitlementAuthority
{
    public function __construct(
        private readonly AcceptedDigitalOrders $orders,
        private readonly VerifiedCommerceIntents $intents,
        private readonly OrderSettlementAuthority $settlements,
        private readonly EntitlementWindowAuthority $windows,
        private readonly OrderAccessHolds $holds,
        private readonly EligibleDigitalReleases $releases,
        private readonly DigitalCapabilities $capabilities,
    ) {}

    public function lock(Organization $organization, int $orderId, bool $metadataOnly = false): ?EntitlementIssueFacts
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Entitlement authority requires a caller transaction.');
        }
        if ($orderId < 1 || Organization::query()->whereKey($organization->id)->lockForUpdate()->first() === null) {
            return null;
        }
        $accepted = $this->orders->find($organization->id, $orderId);
        if ($accepted === null || $accepted->order->organizationId !== $organization->id || $accepted->order->orderId !== $orderId
            || $accepted->order->origin !== 'digital' || $accepted->order->lineId < 1 || ! self::validDigest($accepted->snapshotDigest)) {
            return null;
        }
        $buyer = User::query()->whereKey($accepted->buyerUserId)->lockForUpdate()->first();
        if ($buyer === null || ! $buyer->hasVerifiedEmail()) {
            return null;
        }
        $order = $accepted->order;
        $intent = $this->intents->lock($organization, $buyer, $accepted->intentId);
        if ($intent === null || $intent->organizationId !== $organization->id || $intent->buyerUserId !== $buyer->id
            || $intent->intentId !== $accepted->intentId || $intent->consumedOrderId !== $orderId
            || ! hash_equals($accepted->snapshotDigest, $intent->snapshotDigest) || $intent->purchasePolicyId !== $order->purchasePolicyId
            || $intent->offerCode !== $order->offerCode || $intent->publicationHash !== $order->publicationHash
            || $intent->sellerId !== $order->sellerId || $intent->currency !== $order->currency || $intent->minorUnits !== $order->minorUnits
            || $intent->total !== $order->total) {
            return null;
        }
        $settlement = $this->settlements->lock($organization->id, $orderId);
        if ($settlement === null || ! self::matchesSettlement($accepted, $settlement)) {
            return null;
        }
        $authorityTime = self::utcTime($settlement->verifiedFullAt);
        $acceptedAt = self::utcTime($order->acceptedAt);
        if ($authorityTime === null || $acceptedAt === null || $authorityTime < $acceptedAt || $authorityTime > now()) {
            return null;
        }
        // Aggregate known zero is an independent current restriction, never proof of money received.
        $holds = $this->holds->lock($organization->id, $orderId);
        if ($holds === null || $holds->organizationId !== $organization->id || $holds->orderId !== $orderId
            || $holds->lineId !== $order->lineId || $holds->activeCount !== 0 || $holds->revision < 0) {
            return null;
        }
        $kind = FulfilmentKind::tryFrom($order->fulfilment);
        if ($kind === null || $kind === FulfilmentKind::Service || ! $this->sourceEligible($accepted, $kind, $metadataOnly)) {
            return null;
        }
        $policy = $this->windows->find($organization->id, $orderId, $order->lineId);
        if ($policy === null || ! self::matchesWindow($accepted, $policy, $kind)) {
            return null;
        }
        $window = $policy->nonExpiring
            ? new EntitlementWindow($authorityTime, null)
            : EntitlementWindow::fromApprovedDays($authorityTime, $policy->durationDays);

        return new EntitlementIssueFacts($accepted, $settlement, $policy, $window, $kind);
    }

    private static function matchesSettlement(AcceptedDigitalOrderSnapshot $accepted, VerifiedOrderSettlementSnapshot $settlement): bool
    {
        $order = $accepted->order;
        $total = $order->total;

        return $settlement->organizationId === $order->organizationId && $settlement->orderId === $order->orderId
            && $settlement->lineId === $order->lineId && $settlement->accountId === $order->accountId && $settlement->sellerId === $order->sellerId
            && $settlement->invoiceId > 0 && $settlement->currency === $order->currency && $settlement->minorUnits === $order->minorUnits
            && $order->minorUnits >= 0 && $order->minorUnits <= 4 && is_numeric($total) && bccomp($total, '0', 4) > 0
            && $settlement->total === $total && $settlement->verifiedAmount === $total
            && $settlement->revision > 0 && self::validDigest($settlement->evidenceDigest);
    }

    private static function matchesWindow(AcceptedDigitalOrderSnapshot $accepted, ReviewedEntitlementWindow $policy, FulfilmentKind $kind): bool
    {
        $order = $accepted->order;
        $reviewed = $accepted->accessWindow;
        if ($reviewed === null || ! $reviewed->validFor($kind, $accepted->durationDays)
            || $reviewed->startBasis !== $policy->startBasis || $reviewed->durationDays !== $policy->durationDays || $reviewed->nonExpiring !== $policy->nonExpiring) {
            return false;
        }
        if ($policy->organizationId !== $order->organizationId || $policy->orderId !== $order->orderId || $policy->lineId !== $order->lineId
            || $policy->purchasePolicyId !== $order->purchasePolicyId || ! hash_equals($accepted->snapshotDigest, $policy->snapshotDigest)
            || trim($policy->policyVersion) === '' || mb_strlen($policy->policyVersion) > 100 || ! self::validDigest($policy->policyDigest)
            || $policy->startBasis !== 'verified_settlement') {
            return false;
        }
        if ($policy->nonExpiring) {
            return $policy->durationDays === null && in_array($kind, [FulfilmentKind::Software, FulfilmentKind::Template], true);
        }
        if ($policy->durationDays === null || $policy->durationDays < 1 || $policy->durationDays > 3660) {
            return false;
        }

        return $kind !== FulfilmentKind::Premium || $policy->durationDays === $accepted->durationDays;
    }

    private function sourceEligible(AcceptedDigitalOrderSnapshot $accepted, FulfilmentKind $kind, bool $metadataOnly): bool
    {
        $org = $accepted->order->organizationId;
        if (in_array($kind, [FulfilmentKind::Software, FulfilmentKind::Template], true)) {
            $pin = $accepted->release;
            $source = $pin === null ? null : ($metadataOnly ? $this->releases->findDatabaseMetadata($org, $pin->id) : $this->releases->find($org, $pin->id));

            return $pin !== null && $source !== null && $accepted->capability === null && get_object_vars($source) === get_object_vars($pin);
        }
        $pin = $accepted->capability;
        $source = $pin === null ? null : $this->capabilities->find($org, $kind, $pin->key, $pin->version);
        if ($pin === null || $source === null || $pin->kind !== $kind || $accepted->release !== null || get_object_vars($source) !== get_object_vars($pin)) {
            return false;
        }

        return match ($kind) {
            FulfilmentKind::Premium => $accepted->durationDays !== null && $accepted->durationDays > 0
                && $pin->maxDurationDays !== null && $accepted->durationDays <= $pin->maxDurationDays,
            FulfilmentKind::Generation => $accepted->generationQuota === 1 && $accepted->outputFormat !== null && in_array($accepted->outputFormat, $pin->formats, true),
            default => false,
        };
    }

    private static function validDigest(string $digest): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $digest) === 1;
    }

    private static function utcTime(string $value): ?DateTimeImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|\+00:00)$/D', $value)) {
            return null;
        }
        try {
            $time = CarbonImmutable::parse($value);
        } catch (\Exception) {
            return null;
        }

        return $time->format('Y-m-d\TH:i:s') === substr($value, 0, 19) ? $time : null;
    }
}
