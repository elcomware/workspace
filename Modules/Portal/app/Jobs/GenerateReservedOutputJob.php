<?php

namespace Modules\Portal\Jobs;

use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Portal\Services\Commerce\GenerateReservedOutput;

/** No buyer data or output bytes in queue. Actual worker claims and rechecks durable facts independently. */
final class GenerateReservedOutputJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $organizationId, public int $reservationId) {}

    public function handle(GenerateReservedOutput $worker): void
    {
        if (config('workspace.commerce_generation_dispatch') !== true) {
            return;
        }
        $organization = Organization::query()->find($this->organizationId);
        if ($organization !== null) {
            $worker->handle($organization, $this->reservationId);
        }
    }
}
