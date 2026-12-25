<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Recheck current buyer, lawful commercial scope and independent policy under the organization lock. */
final class AutomaticCheckoutExecutionAuthority
{
    public function __construct(
        private readonly AcceptedOrders $orders,
        private readonly BuyerOrderAccess $buyers,
        private readonly OrderAccessHolds $holds,
        private readonly AutomaticCheckoutPolicies $policies,
        private readonly AutomaticCheckoutExecutionEvidence $evidence,
        private readonly CheckoutDigitalEvidence $digital,
        private readonly CheckoutDigitalPreflight $preflight,
        private readonly CheckoutTrainingEvidence $training,
        private readonly HostedCheckoutResolver $providers,
    ) {}

    /** @return array{order:AcceptedOrderSnapshot,policy:AutomaticCheckoutPolicy,snapshotDigest:string,trainingSeatDigest:?string,witness:CheckoutBuyerWitness}|null */
    public function forBuyer(Organization $org, User $buyer, int $orderId): ?array
    {
        if (DB::transactionLevel() === 0 || DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.automatic_preparation_enabled') !== true
            || config('finance-hosted-checkout.dispatch_enabled') !== true || config('finance-estimates.reviewed_order_invoice_issuance') !== true
            || config('finance-receivable.enabled') !== true || config('finance-provider-capture.enabled') !== true || CheckoutLookupKey::configured() === null) {
            return null;
        }
        $order = $this->orders->find($org->id, $orderId);
        $witness = $order === null ? null : $this->buyers->lockForCheckout($buyer, $org->id, $orderId);
        if ($order === null || $witness === null || $witness->buyerUserId !== $buyer->id || ! OrderIncomeScope::supportsAutomatic($order)) {
            return null;
        }
        $digital = $order->origin === 'digital' ? $this->digital->resolve($order, $witness) : null;
        $training = $order->origin === 'training' ? $this->training->resolve($order, $witness) : null;
        if ($digital !== null && $this->preflight->metadataReady($digital)) {
            $snapshot = $digital->accepted->snapshotDigest;
            $trainingSeat = null;
        } elseif ($training !== null) {
            $snapshot = $training->consentDigest;
            $trainingSeat = $training->digest;
        } else {
            return null;
        }
        $hold = $this->holds->lock($org->id, $orderId);
        if ($hold === null || $hold->organizationId !== $org->id || $hold->orderId !== $orderId || $hold->lineId !== $order->lineId || $hold->activeCount !== 0) {
            return null;
        }
        $policy = $this->policies->lockForOrder($org, $order);
        $context = $policy === null ? null : $this->providers->selected()->contextForCurrency($order->currency);
        if ($policy === null || $context === null || $context != new CheckoutContext($policy->provider, $policy->merchant, $policy->mode)) {
            return null;
        }

        return ['order' => $order, 'policy' => $policy, 'snapshotDigest' => $snapshot, 'trainingSeatDigest' => $trainingSeat, 'witness' => $witness];
    }

    /** Exact durable execution, not a Membership, author or arbitrary caller-provided policy. */
    public function require(Organization $org, AutomaticCheckoutExecution $execution, int $orderId, ?CheckoutBuyerWitness $expectedBuyer = null): AutomaticCheckoutPolicy
    {
        $orgLocked = DB::transactionLevel() > 0 && Organization::query()->whereKey($org->id)->lockForUpdate()->first() !== null;
        $buyer = ! $orgLocked || $execution->buyer_user_id === null ? null : User::query()->whereKey($execution->buyer_user_id)->first();
        $current = $buyer === null ? null : $this->forBuyer($org, $buyer, $orderId);
        $actual = $current === null ? null : $this->evidence->find($current['order'], $execution->id);
        if ($current === null || $actual === null || ($expectedBuyer !== null && $current['witness'] != $expectedBuyer) || $execution->organization_id !== $org->id || $execution->order_id !== $orderId
            || $execution->policy_id !== $current['policy']->id || $execution->purpose !== $current['order']->origin || $execution->snapshot_digest !== $current['snapshotDigest'] || $execution->training_seat_digest !== $current['trainingSeatDigest']
            || $actual->buyer_user_id !== $execution->buyer_user_id || ! hash_equals($actual->binding, $execution->binding)
            || ! hash_equals($actual->binding, AutomaticCheckoutExecutionEvidence::binding($execution, $current['order']))) {
            throw ValidationException::withMessages(['policy' => __('Automatic checkout requires a current independently reviewed seller policy.')]);
        }

        return $current['policy'];
    }

    public function reservationCurrent(Organization $org, HostedCheckoutReservation $reservation): bool
    {
        if ($reservation->automatic_execution_id === null) {
            return true;
        }
        $execution = AutomaticCheckoutExecution::query()->where('organization_id', $org->id)->whereKey($reservation->automatic_execution_id)->first();
        if ($execution === null) {
            return false;
        }
        try {
            $this->require($org, $execution, $reservation->order_id);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }
}
