<?php

namespace Modules\Finance\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Services\ProviderCaptureCompletion;
use RuntimeException;

/** Only trusted internal dispatch. Payload contains scoped durable IDs, not a token/URL/provider claim. */
final class CompleteHostedCheckoutCapture implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $organizationId, public readonly int $reservationId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 30, 120, 300];
    }

    public function handle(ProcessHostedCheckoutCapture $process): void
    {
        if ($process->handle($this->organizationId, $this->reservationId) === ProviderCaptureCompletion::RetryRequired) {
            // Framework retries the same durable source; sensitive exception text never reaches failed jobs.
            throw new RuntimeException('Verified checkout completion needs retry.');
        }
        // Awaiting or review-held evidence does not spin a queue. A new trusted confirmation/reconciliation trigger can resume.
    }
}
