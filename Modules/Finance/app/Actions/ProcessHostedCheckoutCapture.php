<?php

namespace Modules\Finance\Actions;

use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Contracts\Learning\TrainingPaymentAcceptance;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Services\ProviderCaptureCompletion;
use Modules\Finance\Services\ProviderCaptureCompletionRecovery;
use Throwable;

/** Trusted worker only. Each durable phase commits independently; retries never recreate provider sessions or issue new grants. */
final class ProcessHostedCheckoutCapture
{
    public function __construct(private readonly ConfirmHostedCheckout $confirm, private readonly VerifiedProviderCaptures $captures, private readonly PostVerifiedProviderCapture $post, private readonly AcceptedOrders $orders, private readonly DigitalEntitlementIssuance $issue, private readonly ProviderCaptureCompletionRecovery $recovery, private readonly TrainingPaymentAcceptance $training) {}

    public function handle(int $organizationId, int $reservationId, bool $completedOnly = false): ProviderCaptureCompletion
    {
        if (DB::transactionLevel() !== 0 || DB::getDriverName() !== 'pgsql' || config('finance-provider-capture.enabled') !== true || config('finance-provider-capture.automatic_finalize') !== true || $organizationId < 1 || $reservationId < 1) {
            return ProviderCaptureCompletion::Unavailable;
        }
        try {
            $result = $this->attempt($organizationId, $reservationId, $completedOnly);
        } catch (Throwable) {
            $result = ProviderCaptureCompletion::RetryRequired;
        }
        try {
            $this->recovery->remember($organizationId, $reservationId, $result);
        } catch (Throwable) {
            // Durable observation is still recoverable even if writing the operational marker fails.
            return ProviderCaptureCompletion::RetryRequired;
        }

        return $result;
    }

    private function attempt(int $organizationId, int $reservationId, bool $completedOnly): ProviderCaptureCompletion
    {
        $org = Organization::query()->whereKey($organizationId)->first();
        if ($org === null) {
            return ProviderCaptureCompletion::Unavailable;
        }
        $observation = $this->observation($organizationId, $reservationId);
        if ($observation === null) {
            if ($completedOnly) {
                return ProviderCaptureCompletion::Unavailable;
            }
            // Remote authoritative confirmation is outside all database transactions.
            $status = $this->confirm->handle($organizationId, $reservationId, false);
            if ($status !== CheckoutStatus::Completed) {
                if ($status === null && config('finance-hosted-checkout.confirmation_enabled') === true) {
                    return ProviderCaptureCompletion::RetryRequired;
                }

                return $status === CheckoutStatus::Pending ? ProviderCaptureCompletion::AwaitingProvider : ProviderCaptureCompletion::Unavailable;
            }
            $observation = $this->observation($organizationId, $reservationId);
        }
        $proof = $observation === null ? null : $this->captures->find($organizationId, $observation->id);
        if ($proof === null || $proof->reservationId !== $reservationId) {
            return ProviderCaptureCompletion::ObservedNeedsReview;
        }
        // Posting independently revalidates the exact durable witness, scope, holds and reviewed policy under locks.
        $payment = $this->post->handle($organizationId, $proof->observationId);
        if ($payment === null) {
            return ProviderCaptureCompletion::ObservedNeedsReview;
        }
        $order = $this->orders->find($organizationId, $proof->orderId);
        if ($order === null || $order->lineId !== $proof->lineId || $order->sellerId !== $proof->sellerId || $order->accountId !== $proof->accountId) {
            return ProviderCaptureCompletion::SettledDeliveryHeld;
        }
        if ($order->origin === 'training') {
            return match ($this->training->settle($org->id, $order->orderId)) {
                'paid' => ProviderCaptureCompletion::Settled,
                'claimed' => ProviderCaptureCompletion::Fulfilled,
                default => ProviderCaptureCompletion::SettledDeliveryHeld,
            };
        }
        if ($order->origin !== 'digital') {
            return ProviderCaptureCompletion::Settled;
        }

        // This runs after actual Finance posting committed, with no impersonated buyer or staff actor.
        // Portal independently revalidates exact full settlement, current accepted buyer/release/window/holds.
        return $this->issue->issue($org, $order->orderId) === null ? ProviderCaptureCompletion::SettledDeliveryHeld : ProviderCaptureCompletion::Fulfilled;
    }

    private function observation(int $organizationId, int $reservationId): ?HostedCheckoutCaptureObservation
    {
        return HostedCheckoutCaptureObservation::query()->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->first();
    }
}
