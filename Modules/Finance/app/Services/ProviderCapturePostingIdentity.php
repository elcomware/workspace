<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\VerifiedProviderCaptureProof;
use Modules\Finance\Models\ProviderCapturePosting;

final class ProviderCapturePostingIdentity
{
    public static function binding(VerifiedProviderCaptureProof $proof, ProviderCapturePosting $posting): string
    {
        return hash('sha256', json_encode(['verified_provider_capture_posting_v1', $proof->organizationId, $proof->orderId, $proof->lineId, $proof->invoiceId, $proof->sellerId, $proof->accountId,
            $proof->reservationId, $proof->claimId, $proof->preflightId, $proof->sessionId, $proof->observationId, $proof->context->provider, $proof->context->merchant, $proof->context->mode,
            $proof->captureIdentityDigest, $proof->amountMinor, $proof->minorUnits, $proof->currency, $proof->possibleCaptureFrom, $proof->observedAt, $proof->providerCapturedAt, $proof->timingBasis,
            $posting->clearing_policy_id, $posting->clearing_approval_id, $posting->receivable_entry_id, $posting->receivable_line_id, $posting->clearing_account_id, $posting->receivable_account_id,
            $posting->amount, $posting->posting_date->toDateString(), $posting->posted_at->copy()->utc()->format('Y-m-d\\TH:i:sP')], JSON_THROW_ON_ERROR));
    }
}
