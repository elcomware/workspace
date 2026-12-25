<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullProviderCaptureCompletion::class)]
interface ProviderCaptureCompletion
{
    /** After committed verified observation only; schedule independent completion, never infer paid from a callback. */
    public function schedule(int $organizationId, int $reservationId, int $observationId): void;
}
