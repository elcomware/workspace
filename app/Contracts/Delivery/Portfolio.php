<?php

namespace App\Contracts\Delivery;

/**
 * Every project of an organisation with its tasks: enough for timelines,
 * completion meters, points delivered, workload per member and deadlines.
 */
final readonly class Portfolio
{
    /**
     * @param  list<PortfolioProject>  $projects  Newest first.
     * @param  list<PortfolioTask>  $tasks
     */
    public function __construct(
        public array $projects = [],
        public array $tasks = [],
    ) {}
}
