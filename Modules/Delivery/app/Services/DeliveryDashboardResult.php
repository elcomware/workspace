<?php

namespace Modules\Delivery\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Delivery\Models\Project;

/** Request-local handoff, not an Inertia prop. */
final readonly class DeliveryDashboardResult
{
    /**
     * @param  array<string,mixed>  $props
     * @param  Collection<int,Project>|null  $portfolioProjects
     */
    public function __construct(public array $props, public ?Collection $portfolioProjects) {}
}
