<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\VerifiedProviderCaptureProof;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;

/** Read only the immutable observation and exact pinned tuple. No provider request, credentials, buyer grant or settlement inference. */
final class FinanceVerifiedProviderCaptures implements VerifiedProviderCaptures
{
    public function find(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof
    {
        return $this->read($organizationId, $observationId, false);
    }

    public function lock(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Verified provider capture lock requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }

        return $this->read($organizationId, $observationId, true);
    }

    private function read(int $organizationId, int $observationId, bool $lock): ?VerifiedProviderCaptureProof
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }
        $query = HostedCheckoutCaptureObservation::query()->where('organization_id', $organizationId)->whereKey($observationId);
        $observation = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($observation === null || $observation->observed_at->isFuture() || $observation->observed_at->lt($observation->possible_capture_from)
            || preg_match('/\A[a-f0-9]{64}\z/', $observation->capture_identity_digest) !== 1 || ! in_array($observation->capture_source_kind, ['session_full_capture', 'provider_capture_reference'], true)) {
            return null;
        }
        if (($observation->timing_basis === 'verified_observed' && $observation->provider_captured_at !== null)
            || ($observation->timing_basis === 'provider_captured' && ($observation->provider_captured_at === null || $observation->provider_captured_at->lt($observation->possible_capture_from) || $observation->provider_captured_at->gt($observation->observed_at)))
            || ! in_array($observation->timing_basis, ['verified_observed', 'provider_captured'], true)) {
            return null;
        }
        $slots = HostedCheckoutReservation::query()->where('organization_id', $organizationId)->whereKey($observation->reservation_id);
        $slot = ($lock ? $slots->lockForUpdate() : $slots)->first();
        $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $organizationId)->where('reservation_id', $observation->reservation_id)->whereKey($observation->claim_id)->first();
        $preflight = HostedCheckoutDispatchPreflight::query()->where('organization_id', $organizationId)->where('claim_id', $observation->claim_id)->whereKey($observation->preflight_id)->first();
        $session = HostedCheckoutSession::query()->where('organization_id', $organizationId)->where('reservation_id', $observation->reservation_id)->whereKey($observation->session_id)->first(['id', 'organization_id', 'reservation_id', 'recorded_at']);
        if ($slot === null || $claim === null || $preflight === null || $session === null || $claim->order_line_id !== $slot->order_line_id
            || $preflight->checked_at->gt($claim->claimed_at) || $session->recorded_at->lt($claim->claimed_at) || $session->recorded_at->gt($observation->observed_at)
            || $claim->claimed_at->copy()->utc()->format('Y-m-d\TH:i:sP') !== $observation->possible_capture_from->copy()->utc()->format('Y-m-d\TH:i:sP')) {
            return null;
        }
        foreach (['order_id', 'order_line_id', 'invoice_id', 'seller_id', 'account_id', 'provider', 'merchant', 'mode', 'currency', 'minor_units', 'amount_minor'] as $field) {
            if ($observation->getAttribute($field) !== $slot->getAttribute($field)) {
                return null;
            }
        }

        return new VerifiedProviderCaptureProof($organizationId, $observation->order_id, $observation->order_line_id, $observation->invoice_id, $observation->seller_id, $observation->account_id,
            $observation->reservation_id, $observation->claim_id, $observation->preflight_id, $observation->session_id, $observation->id,
            new CheckoutContext($observation->provider, $observation->merchant, $observation->mode), $observation->capture_identity_digest, $observation->amount_minor,
            $observation->minor_units, $observation->currency, $observation->possible_capture_from->copy()->utc()->format('Y-m-d\TH:i:sP'), $observation->observed_at->copy()->utc()->format('Y-m-d\TH:i:sP'),
            $observation->provider_captured_at?->copy()->utc()->format('Y-m-d\TH:i:sP'), $observation->timing_basis);
    }
}
