<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Commerce\BuyerCheckout;
use App\Contracts\Commerce\BuyerCheckoutDestination;
use App\Contracts\Commerce\BuyerCheckoutStatus;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Finance\Jobs\ConfirmHostedCheckoutJob;
use Modules\Finance\Jobs\RunBuyerHostedCheckout;
use Modules\Finance\Models\HostedCheckoutBuyerRequest;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Services\BuyerCheckoutEligibility;
use Modules\Finance\Services\BuyerCheckoutFacts;
use Modules\Finance\Services\BuyerCheckoutGate;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Throwable;

final class FinanceBuyerCheckout implements BuyerCheckout
{
    private const int RETRY_AFTER_SECONDS = 900;

    public function __construct(private readonly BuyerOrderAccess $buyers, private readonly AcceptedOrders $orders, private readonly OrderBilling $billing,
        private readonly OrderAccessHolds $holds, private readonly OrderSettlementAuthority $settlement, private readonly BuyerCheckoutEligibility $eligibility, private readonly HostedCheckoutSessionVault $vault) {}

    public function read(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutStatus
    {
        if (! self::authenticated($buyer, $orderId)) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId): ?BuyerCheckoutStatus {
            $facts = $this->current($organization, $buyer, $orderId);

            return $facts === null ? null : $this->status($facts);
        });
    }

    public function start(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutStatus
    {
        if (! self::authenticated($buyer, $orderId) || ! BuyerCheckoutGate::enabled()) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId): ?BuyerCheckoutStatus {
            $facts = $this->current($organization, $buyer, $orderId);
            if ($facts === null || $facts->billing === null) {
                return null;
            }
            $candidate = $this->eligibility->candidate($facts);
            if ($candidate === null || ! $this->eligibility->canRequest($candidate)) {
                return null;
            }
            $r = $candidate->reservation;
            $request = HostedCheckoutBuyerRequest::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->lockForUpdate()->first();
            if ($request !== null && ($request->buyer_user_id !== $buyer->id || $request->state === 'finished')) {
                return null;
            }
            if ($request === null) {
                $request = HostedCheckoutBuyerRequest::create(['organization_id' => $r->organization_id, 'reservation_id' => $r->id, 'buyer_user_id' => $buyer->id,
                    'generation' => 1, 'state' => 'queued', 'requested_at' => now(), 'queued_at' => now()]);
            } elseif (self::pending($request)) {
                return new BuyerCheckoutStatus('preparing', $facts->billing->verifiedReceived, $facts->billing->remaining);
            } else {
                $request->forceFill(['generation' => $request->generation + 1, 'state' => 'queued', 'queued_at' => now()])->save();
            }
            // Same DB connection and open transaction. A queue failure rolls back the durable request.
            Queue::connection('commerce_checkout_database')->pushOn('commerce-checkout', new RunBuyerHostedCheckout($request->id, $request->generation));

            return new BuyerCheckoutStatus('preparing', $facts->billing->verifiedReceived, $facts->billing->remaining);
        });
    }

    public function redirect(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutDestination
    {
        if (! self::authenticated($buyer, $orderId) || ! BuyerCheckoutGate::enabled()) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId): ?BuyerCheckoutDestination {
            $facts = $this->current($organization, $buyer, $orderId);
            $candidate = $facts === null ? null : $this->eligibility->candidate($facts);

            return $facts === null || $candidate === null ? null : $this->eligibility->destination($facts, $candidate);
        });
    }

    public function refresh(Organization $organization, User $buyer, int $orderId): bool
    {
        if (! self::authenticated($buyer, $orderId) || ! BuyerCheckoutGate::confirmationEnabled()) {
            return false;
        }
        $id = DB::transaction(function () use ($organization, $buyer, $orderId): ?int {
            $facts = $this->current($organization, $buyer, $orderId);
            $reservation = $facts === null ? null : $this->eligibility->confirmationReservation($facts);
            if ($facts === null || $reservation === null) {
                return null;
            }
            $attempt = $this->vault->confirmationAttempt($organization->id, $reservation->id);

            return $attempt !== null && $attempt->orderId === $orderId && $attempt->lineId === $facts->order->lineId && $attempt->accountId === $facts->order->accountId
                && $attempt->identity->mode === 'sandbox' ? $reservation->id : null;
        });
        if ($id === null) {
            return false;
        }
        try {
            ConfirmHostedCheckoutJob::dispatch($organization->id, $id)->onConnection('commerce_checkout_database')->onQueue('commerce-checkout');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function authenticated(User $buyer, int $orderId): bool
    {
        return DB::getDriverName() === 'pgsql' && Auth::guard('web')->id() === $buyer->id && $orderId > 0;
    }

    private function current(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutFacts
    {
        $witness = $this->buyers->lockForCheckout($buyer, $organization->id, $orderId);
        if ($witness === null || $witness->organizationId !== $organization->id || $witness->orderId !== $orderId || $witness->buyerUserId !== $buyer->id) {
            return null;
        }
        $order = $this->orders->find($organization->id, $orderId);
        if ($order === null || $order->organizationId !== $organization->id || $order->orderId !== $orderId || $order->lineId !== $witness->lineId || $order->accountId !== $witness->accountId || $order->origin !== $witness->origin) {
            return null;
        }

        return new BuyerCheckoutFacts($witness, $order, $this->billing->lock($organization->id, $orderId), $this->holds->lock($organization->id, $orderId));
    }

    private function status(BuyerCheckoutFacts $facts): BuyerCheckoutStatus
    {
        $order = $facts->order;
        $billing = $facts->billing;
        $holds = $facts->holds;
        if ($holds === null || $holds->organizationId !== $order->organizationId || $holds->orderId !== $order->orderId || $holds->lineId !== $order->lineId || $holds->activeCount !== 0 || $holds->revision < 0) {
            return new BuyerCheckoutStatus('under_review');
        }
        if ($billing === null || $billing->organizationId !== $order->organizationId || $billing->orderId !== $order->orderId || $billing->accountId !== $order->accountId
            || $billing->sellerId !== $order->sellerId || $billing->currency !== $order->currency || $billing->minorUnits !== $order->minorUnits || $billing->total !== $order->total || ! in_array($billing->state, ['collectible', 'settled'], true)) {
            return new BuyerCheckoutStatus('unavailable');
        }
        if ($billing->state === 'settled') {
            $verified = $this->settlement->lock($order->organizationId, $order->orderId);
            if ($verified === null || $verified->organizationId !== $order->organizationId || $verified->orderId !== $order->orderId || $verified->lineId !== $order->lineId
                || $verified->accountId !== $order->accountId || $verified->sellerId !== $order->sellerId || $verified->invoiceId !== $billing->invoiceId
                || $verified->currency !== $order->currency || $verified->minorUnits !== $order->minorUnits || $verified->total !== $order->total
                || $verified->verifiedAmount !== $order->total || $billing->verifiedReceived !== $order->total || $billing->remaining !== '0.0000') {
                return new BuyerCheckoutStatus('under_review');
            }

            return new BuyerCheckoutStatus('verified_paid', $verified->verifiedAmount, $billing->remaining);
        }
        if (HostedCheckoutCaptureObservation::query()->where('organization_id', $order->organizationId)->where('order_id', $order->orderId)->exists()) {
            return new BuyerCheckoutStatus('under_review');
        }
        if ($this->eligibility->confirmationReservation($facts) !== null) {
            return new BuyerCheckoutStatus('confirmation_pending', $billing->verifiedReceived, $billing->remaining, false, false, BuyerCheckoutGate::confirmationEnabled());
        }
        $candidate = $this->eligibility->candidate($facts);
        if ($candidate !== null) {
            if ($this->eligibility->readySession($facts, $candidate) !== null) {
                return new BuyerCheckoutStatus('ready', $billing->verifiedReceived, $billing->remaining, false, true);
            }
            $request = HostedCheckoutBuyerRequest::query()->where('organization_id', $order->organizationId)->where('reservation_id', $candidate->reservation->id)->first();
            if ($this->eligibility->canRequest($candidate) && ($request === null || ($request->buyer_user_id === $facts->witness->buyerUserId && $request->state !== 'finished'))) {
                if ($request !== null && self::pending($request)) {
                    return new BuyerCheckoutStatus('preparing', $billing->verifiedReceived, $billing->remaining);
                }

                return new BuyerCheckoutStatus('awaiting_payment', $billing->verifiedReceived, $billing->remaining, true);
            }
            if ($candidate->reservation->state !== 'reserved') {
                return new BuyerCheckoutStatus('under_review');
            }
        }

        return new BuyerCheckoutStatus($billing->verifiedReceived === '0.0000' ? 'awaiting_payment' : 'partial_payment', $billing->verifiedReceived, $billing->remaining);
    }

    private static function pending(HostedCheckoutBuyerRequest $request): bool
    {
        return $request->state === 'queued' && $request->queued_at->gt(now()->subSeconds(self::RETRY_AFTER_SECONDS));
    }
}
