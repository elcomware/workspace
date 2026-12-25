<?php

namespace Modules\Finance\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Finance\Actions\RecheckHostedCheckout;

final class ConfirmHostedCheckoutJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public function __construct(public int $organizationId, public int $reservationId, public bool $automatic = false) {}

    public function uniqueId(): string
    {
        return $this->organizationId.':'.$this->reservationId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(RecheckHostedCheckout $recheck): void
    {
        $recheck->handle($this->organizationId, $this->reservationId, $this->automatic);
    }
}
