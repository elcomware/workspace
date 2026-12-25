<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Digital orders require independently reviewed access terms and current supported fulfilment before a new charge. */
final class CheckoutDigitalPreflight
{
    public function __construct(private readonly CheckoutDigitalEvidence $digital, private readonly CheckoutFileEligibility $files, private readonly HostedCheckoutReleaseReadiness $readiness, private readonly DigitalCapabilities $capabilities) {}

    /** @return array{digital_snapshot_digest:?string,digital_window_digest:?string,release_readiness_id:?int}|null */
    public function resolve(AcceptedOrderSnapshot $order, CheckoutBuyerWitness $buyer, HostedCheckoutReservation $reservation): ?array
    {
        if ($order->origin === 'fixed_request') {
            return $order->fulfilment === 'service' ? ['digital_snapshot_digest' => null, 'digital_window_digest' => null, 'release_readiness_id' => null] : null;
        }
        if ($order->origin !== 'digital') {
            return null;
        }
        $reviewed = $this->digital->resolve($order, $buyer);
        if ($reviewed === null) {
            return null;
        }
        $accepted = $reviewed->accepted;
        $window = $reviewed->window;
        $kind = $reviewed->kind;
        if (in_array($kind, [FulfilmentKind::Software, FulfilmentKind::Template], true)) {
            $release = $this->files->resolve($reviewed);
            $proof = $release === null ? null : $this->readiness->fresh($reservation, $reviewed, $release);

            return $proof === null ? null : ['digital_snapshot_digest' => $window->snapshotDigest, 'digital_window_digest' => $window->policyDigest, 'release_readiness_id' => $proof->id];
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

        return $supported ? ['digital_snapshot_digest' => $window->snapshotDigest, 'digital_window_digest' => $window->policyDigest, 'release_readiness_id' => null] : null;
    }
}
