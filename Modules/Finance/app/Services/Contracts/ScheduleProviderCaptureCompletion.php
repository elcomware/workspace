<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Commerce\ProviderCaptureCompletion;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Jobs\CompleteHostedCheckoutCapture;

/** Trusted post-commit bridge, exact durable observation only; no provider or financial work in scheduling. */
final class ScheduleProviderCaptureCompletion implements ProviderCaptureCompletion
{
    public function __construct(private readonly VerifiedProviderCaptures $captures) {}

    public function schedule(int $organizationId, int $reservationId, int $observationId): void
    {
        if (DB::transactionLevel() !== 0 || config('finance-provider-capture.enabled') !== true || config('finance-provider-capture.automatic_finalize') !== true) {
            return;
        }
        $proof = $this->captures->find($organizationId, $observationId);
        if ($proof === null || $proof->reservationId !== $reservationId) {
            return;
        }
        CompleteHostedCheckoutCapture::dispatch($organizationId, $reservationId);
    }
}
