<?php

namespace App\Contracts\Commerce;

final class NullProviderCaptureCompletion implements ProviderCaptureCompletion
{
    public function schedule(int $organizationId, int $reservationId, int $observationId): void {}
}
