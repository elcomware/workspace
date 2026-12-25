<?php

namespace Modules\Finance\Console;

use Illuminate\Console\Command;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Services\ProviderCaptureCompletion;
use Modules\Finance\Services\ProviderCaptureCompletionRecovery;

/** Recover completed observations after enqueue/worker failure, never poll unconfirmed sessions. */
final class ReconcileProviderCaptureCompletion extends Command
{
    protected $signature = 'finance:reconcile-provider-captures {--limit=20}';

    protected $description = 'Recover bounded durable completed checkout captures without a provider request';

    public function handle(ProviderCaptureCompletionRecovery $recovery, ProcessHostedCheckoutCapture $process): int
    {
        $limit = $this->option('limit');
        if (! is_string($limit) || ! preg_match('/^[1-9][0-9]?$/D', $limit) || (int) $limit > 50) {
            $this->error('Invalid recovery batch size (1–50).');

            return self::FAILURE;
        }
        $results = [];
        foreach ($recovery->due((int) $limit) as $candidate) {
            $result = $process->handle($candidate['organizationId'], $candidate['reservationId'], completedOnly: true);
            $results[$result->value] = ($results[$result->value] ?? 0) + 1;
        }
        foreach ($results as $state => $count) {
            $this->line($state.': '.$count);
        }

        return isset($results[ProviderCaptureCompletion::RetryRequired->value]) ? self::FAILURE : self::SUCCESS;
    }
}
