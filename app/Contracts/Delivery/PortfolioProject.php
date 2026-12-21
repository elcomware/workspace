<?php

namespace App\Contracts\Delivery;

/**
 * A delivery project with its board lanes.
 */
final readonly class PortfolioProject
{
    /**
     * @param  'Discover'|'Develop'|'Deploy'|'Complete'  $phase  Delivery phase derived from the project status.
     * @param  list<PortfolioLane>  $lanes  Board columns in order.
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $client,
        public string $status,
        public string $phase,
        public ?int $leadMemberId,
        public ?string $leadName,
        public ?string $starts,
        public ?string $due,
        public array $lanes,
    ) {}
}
