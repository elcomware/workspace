<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutReleaseReadinessProof;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Services\CheckoutDatabaseBoundary;
use Modules\Finance\Services\CheckoutDigitalEvidence;
use Modules\Finance\Services\CheckoutFileEligibility;
use Modules\Finance\Services\CheckoutFilePreparation;
use Modules\Finance\Services\CheckoutFinancePreflight;
use Modules\Finance\Services\CheckoutReadinessState;
use Modules\Finance\Services\CheckoutReservationFacts;
use Modules\Finance\Services\HostedCheckoutReleaseReadiness;
use Throwable;

/** Trusted internal preparation. Never expose as an upload/proof endpoint or call while a database transaction is open. */
final class PrepareHostedCheckoutRelease
{
    private const int LEASE_SECONDS = 900;

    public function __construct(
        private readonly BuyerOrderAccess $buyers,
        private readonly AcceptedOrders $orders,
        private readonly OrderBilling $billing,
        private readonly OrderAccessHolds $holds,
        private readonly HostedCheckoutResolver $checkouts,
        private readonly CheckoutFinancePreflight $finance,
        private readonly CheckoutDigitalEvidence $digital,
        private readonly CheckoutFileEligibility $files,
        private readonly HostedCheckoutReleaseReadiness $readiness,
        private readonly EligibleDigitalReleases $releases,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, User $buyer, int $orderId): CheckoutReadinessState
    {
        if (DB::transactionLevel() !== 0 || DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.dispatch_enabled') !== true
            || HostedCheckoutReleaseReadiness::freshnessSeconds() === null || $orderId < 1) {
            return CheckoutReadinessState::Unavailable;
        }
        // Local server-generated opaque lease only; no caller-provided byte digest or receipt.
        $digest = hash('sha256', random_bytes(32));
        $initial = DB::transaction(function () use ($organization, $buyer, $orderId, $digest): CheckoutFilePreparation|CheckoutReadinessState {
            $candidate = $this->candidate($organization, $buyer, $orderId);
            if ($candidate === null) {
                return CheckoutReadinessState::Unavailable;
            }
            if ($this->readiness->fresh($candidate->reservation, $candidate->reviewed, $candidate->release) !== null) {
                return CheckoutReadinessState::Ready;
            }
            $key = ['organization_id' => $organization->id, 'reservation_id' => $candidate->reservation->id];
            $lease = DB::table('hosted_checkout_readiness_leases')->where($key)->lockForUpdate()->first();
            if ($lease !== null && Carbon::parse($lease->expires_at)->gt(now())) {
                return CheckoutReadinessState::Pending;
            }
            DB::table('hosted_checkout_readiness_leases')->updateOrInsert($key, ['lease_digest' => $digest, 'expires_at' => now()->addSeconds(self::LEASE_SECONDS)]);

            return $candidate;
        });
        if ($initial instanceof CheckoutReadinessState) {
            return $initial;
        }
        if (! CheckoutDatabaseBoundary::outsideTransaction()) {
            return CheckoutReadinessState::Unavailable;
        }
        // The full bounded actual asset and rights-evidence verification may use remote storage. No locks held here.
        try {
            $verified = $this->releases->verifyStoredBytes($organization->id, $initial->release->id);
        } catch (Throwable) {
            // Storage errors may contain confidential paths. Preserve only generic unavailable state.
            $verified = null;
        }
        $observedAt = now()->utc();
        $key = ['organization_id' => $organization->id, 'reservation_id' => $initial->reservation->id];

        return DB::transaction(function () use ($organization, $buyer, $orderId, $digest, $initial, $verified, $observedAt, $key): CheckoutReadinessState {
            $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
            if ($org === null) {
                return CheckoutReadinessState::Unavailable;
            }
            $lease = DB::table('hosted_checkout_readiness_leases')->where($key)->lockForUpdate()->first();
            if ($lease === null || ! hash_equals((string) $lease->lease_digest, $digest)) {
                return CheckoutReadinessState::Unavailable; // Another worker may own the renewed lease. Never remove it.
            }
            $current = $this->candidate($organization, $buyer, $orderId);
            $seconds = HostedCheckoutReleaseReadiness::freshnessSeconds();
            if (Carbon::parse($lease->expires_at)->lte(now()) || $current === null || $seconds === null || $observedAt->isFuture() || $observedAt->lte(now()->subSeconds($seconds))
                || $verified === null || get_object_vars($verified) !== get_object_vars($initial->release)
                || HostedCheckoutReleaseReadiness::facts($initial->reservation, $initial->reviewed, $initial->release) !== HostedCheckoutReleaseReadiness::facts($current->reservation, $current->reviewed, $current->release)) {
                DB::table('hosted_checkout_readiness_leases')->where($key)->where('lease_digest', $digest)->delete();

                return CheckoutReadinessState::Unavailable;
            }
            $proof = HostedCheckoutReleaseReadinessProof::create(HostedCheckoutReleaseReadiness::facts($current->reservation, $current->reviewed, $current->release) + ['verified_at' => $observedAt]);
            $this->audit->record($org, null, 'finance.checkout.release_readiness_verified', 'hosted_checkout_reservation', $current->reservation->id, ['readiness_id' => $proof->id]);
            DB::table('hosted_checkout_readiness_leases')->where($key)->where('lease_digest', $digest)->delete();

            return CheckoutReadinessState::Ready;
        });
    }

    /** Caller-owned short transaction only. The same exact authority is rechecked after reading bytes. */
    private function candidate(Organization $organization, User $buyer, int $orderId): ?CheckoutFilePreparation
    {
        $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
        if ($org === null || config('finance-hosted-checkout.dispatch_enabled') !== true) {
            return null;
        }
        $witness = $this->buyers->lockForCheckout($buyer, $org->id, $orderId);
        if ($witness === null || $witness->buyerUserId !== $buyer->id || $witness->organizationId !== $org->id || $witness->orderId !== $orderId || $witness->origin !== 'digital') {
            return null;
        }
        $billing = $this->billing->lock($org->id, $orderId);
        if ($billing === null || $billing->state !== 'collectible') {
            return null;
        }
        $order = $this->orders->find($org->id, $orderId);
        if ($order === null || $order->origin !== 'digital') {
            return null;
        }
        $holds = $this->holds->lock($org->id, $orderId);
        if ($holds === null || $holds->organizationId !== $org->id || $holds->orderId !== $orderId || $holds->lineId !== $order->lineId || $holds->activeCount !== 0 || $holds->revision < 0) {
            return null;
        }
        $reservation = HostedCheckoutReservation::query()->where('organization_id', $org->id)->where('order_id', $orderId)->lockForUpdate()->first();
        if ($reservation === null || $reservation->state !== 'reserved' || ! CheckoutReservationFacts::matches($reservation, $billing, $order)
            || HostedCheckoutDispatchClaim::query()->where('organization_id', $org->id)->where('reservation_id', $reservation->id)->exists()) {
            return null;
        }
        try {
            if (CheckoutMinorUnits::fromAcceptedDecimal($billing->remaining, $order->minorUnits) !== $reservation->amount_minor) {
                return null;
            }
        } catch (InvalidArgumentException) {
            return null;
        }
        $context = $this->checkouts->selected()->contextForCurrency($order->currency);
        if ($context === null || $context->mode !== 'sandbox' || $context->provider !== $reservation->provider || $context->merchant !== $reservation->merchant || $context->mode !== $reservation->mode
            || $this->finance->resolve($order, $billing, $context) === null) {
            return null;
        }
        $reviewed = $this->digital->resolve($order, $witness);
        $release = $reviewed === null ? null : $this->files->resolve($reviewed);

        return $reviewed !== null && $release !== null ? new CheckoutFilePreparation($reservation, $reviewed, $release) : null;
    }
}
