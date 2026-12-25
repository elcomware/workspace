<?php

namespace Modules\Finance\Services;

/** Internal routing clue only. Re-authorization is required before acting on it. */
final readonly class HostedCheckoutSessionLocator
{
    public function __construct(public int $organizationId, public int $reservationId, public int $sessionId) {}
}
