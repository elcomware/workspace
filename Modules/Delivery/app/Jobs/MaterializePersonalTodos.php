<?php

namespace Modules\Delivery\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;

final class MaterializePersonalTodos implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public function __construct(public int $organizationId, public int $seriesId) {}

    public function uniqueId(): string
    {
        return $this->organizationId.':'.$this->seriesId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(PersonalTodos $todos): void
    {
        // The service clamps this coarse UTC horizon to the pinned local day.
        $todos->materialize($this->seriesId, $this->organizationId, now('UTC')->addDays(43)->toDateString());
    }
}
