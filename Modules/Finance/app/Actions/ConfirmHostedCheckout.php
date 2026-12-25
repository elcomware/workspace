<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Commerce\ProviderCaptureCompletion;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Models\Organization;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Services\CheckoutConfirmationAttempt;
use Modules\Finance\Services\CheckoutLookupKey;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Throwable;

/** Internal pinned authoritative confirmation read only. No notification assertion, buyer redirect, accounting or grant. */
final class ConfirmHostedCheckout
{
    public function __construct(private readonly HostedCheckoutSessionVault $vault, private readonly HostedCheckoutResolver $providers, private readonly VerifiedProviderCaptures $captures, private readonly ProviderCaptureCompletion $completion, private readonly AuditTrail $audit) {}

    public function handle(int $organizationId, int $reservationId, bool $scheduleCompletion = true): ?CheckoutStatus
    {
        if (DB::transactionLevel() !== 0 || DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.confirmation_enabled') !== true || $organizationId < 1 || $reservationId < 1) {
            return null;
        }
        try {
            $attempt = $this->vault->confirmationAttempt($organizationId, $reservationId);
            if ($attempt === null || $attempt->identity->mode !== 'sandbox') {
                return null;
            }
            $existing = $this->observation($attempt);
            if ($existing !== null) {
                return $this->captures->find($organizationId, $existing->id) === null ? null : CheckoutStatus::Completed;
            }
            // Pinned historical provider only, not current selection or buyer access. A confirmation GET can be safely repeated later.
            $provider = $this->providers->forProvider($attempt->identity->provider);
            $result = $provider->confirmEvidence($attempt->request, $attempt->identity);
            $observedAt = now()->utc()->format('Y-m-d\TH:i:sP');
            if (! self::matches($attempt, $result)) {
                return null;
            }
            if ($result->status !== CheckoutStatus::Completed) {
                if ($result->captureSourceKind !== null || $result->captureReference !== null || $result->providerCapturedAt !== null) {
                    return null;
                }

                return $result->status;
            }
            if ($result->captureSourceKind === null || ! self::validTiming($attempt, $result, $observedAt)) {
                return null;
            }

            return $this->record($attempt, $result, $observedAt, $scheduleCompletion) ? CheckoutStatus::Completed : null;
        } catch (Throwable) {
            // No raw provider response, token, URL, exception details or personal data in logs; no state asserted as paid.
            return null;
        }
    }

    private function record(CheckoutConfirmationAttempt $attempt, CheckoutConfirmation $result, string $observedAt, bool $scheduleCompletion): bool
    {
        return DB::transaction(function () use ($attempt, $result, $observedAt, $scheduleCompletion): bool {
            $org = Organization::query()->whereKey($attempt->organizationId)->lockForUpdate()->first();
            $current = $org === null ? null : $this->vault->confirmationAttempt($attempt->organizationId, $attempt->reservationId);
            $key = CheckoutLookupKey::configured();
            $kind = $result->captureSourceKind;
            if ($org === null || $current === null || $current != $attempt || $key === null || $kind === null) {
                return false;
            }
            $digest = $key->captureDigest($current->identity, $kind, $result->captureReference);
            if ($digest === null) {
                return false;
            }
            $existing = $this->observation($current);
            if ($existing !== null) {
                // First verified observation is retained forever; never invent a different captured time or identity on replay.
                return hash_equals($existing->capture_identity_digest, $digest) && $existing->capture_source_kind === $kind
                    && $existing->provider_captured_at?->copy()->utc()->format('Y-m-d\TH:i:sP') === $result->providerCapturedAt
                    && $this->captures->lock($org->id, $existing->id) !== null;
            }
            if (HostedCheckoutCaptureObservation::query()->where('capture_identity_digest', $digest)->exists()) {
                return false;
            }
            try {
                $observation = DB::transaction(fn () => HostedCheckoutCaptureObservation::create([
                    'organization_id' => $current->organizationId, 'reservation_id' => $current->reservationId, 'claim_id' => $current->claimId,
                    'preflight_id' => $current->preflightId, 'session_id' => $current->sessionId, 'order_id' => $current->orderId, 'order_line_id' => $current->lineId,
                    'invoice_id' => $current->invoiceId, 'seller_id' => $current->sellerId, 'account_id' => $current->accountId,
                    'provider' => $current->identity->provider, 'merchant' => $current->identity->merchant, 'mode' => $current->identity->mode,
                    'currency' => $current->request->currency, 'minor_units' => $current->minorUnits, 'amount_minor' => $current->request->amountMinor,
                    'capture_source_kind' => $kind, 'capture_identity_digest' => $digest, 'possible_capture_from' => $current->possibleCaptureFrom,
                    'observed_at' => $observedAt, 'provider_captured_at' => $result->providerCapturedAt, 'timing_basis' => $result->providerCapturedAt === null ? 'verified_observed' : 'provider_captured',
                ]));
            } catch (UniqueConstraintViolationException) {
                // A different session cannot claim the same actual provider capture. Savepoint preserves the outer transaction.
                return false;
            }
            if ($this->captures->lock($org->id, $observation->id) === null) {
                throw new LogicException('Unable to verify the durable provider capture observation.');
            }
            $this->audit->record($org, null, 'finance.checkout.capture_observed', 'hosted_checkout_reservation', $current->reservationId,
                ['observation_id' => $observation->id, 'timing_basis' => $observation->timing_basis]);
            if ($scheduleCompletion && config('finance-provider-capture.enabled') === true && config('finance-provider-capture.automatic_finalize') === true) {
                DB::afterCommit(function () use ($org, $current, $observation): void {
                    try {
                        $this->completion->schedule($org->id, $current->reservationId, $observation->id);
                    } catch (Throwable) {
                        // Durable verified observation remains available to independent reconciliation. Never erase actual funds.
                    }
                });
            }

            return true;
        });
    }

    private function observation(CheckoutConfirmationAttempt $attempt): ?HostedCheckoutCaptureObservation
    {
        return HostedCheckoutCaptureObservation::query()->where('organization_id', $attempt->organizationId)->where('reservation_id', $attempt->reservationId)->where('session_id', $attempt->sessionId)->first();
    }

    private static function matches(CheckoutConfirmationAttempt $attempt, CheckoutConfirmation $result): bool
    {
        return $result->identity->provider === $attempt->identity->provider && $result->identity->merchant === $attempt->identity->merchant
            && $result->identity->mode === $attempt->identity->mode && hash_equals($attempt->identity->externalReference, $result->identity->externalReference)
            && $result->reference === $attempt->request->reference && $result->amountMinor === $attempt->request->amountMinor && $result->currency === $attempt->request->currency;
    }

    private static function validTiming(CheckoutConfirmationAttempt $attempt, CheckoutConfirmation $result, string $observedAt): bool
    {
        if (! in_array($result->captureSourceKind, ['session_full_capture', 'provider_capture_reference'], true) || $observedAt < $attempt->possibleCaptureFrom) {
            return false;
        }
        if ($result->providerCapturedAt === null) {
            return true; // Explicitly observed, never an invented capture timestamp.
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $result->providerCapturedAt);

        return $date !== false && $date->format('Y-m-d\TH:i:sP') === $result->providerCapturedAt && str_ends_with($result->providerCapturedAt, '+00:00')
            && $result->providerCapturedAt >= $attempt->possibleCaptureFrom && $result->providerCapturedAt <= $observedAt;
    }
}
