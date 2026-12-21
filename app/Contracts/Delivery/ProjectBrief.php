<?php

namespace App\Contracts\Delivery;

final readonly class ProjectBrief
{
    /** @param list<string> $scope */
    public function __construct(
        public int $organizationId, public int $actorId, public int $ownerId,
        public int $accountId, public int $contractId, public string $title,
        public string $objective, public array $scope, public string $notes,
        public string $currency, public string $start, public string $stage,
    ) {}
}
