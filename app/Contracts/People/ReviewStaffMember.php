<?php

namespace App\Contracts\People;

final readonly class ReviewStaffMember
{
    public function __construct(
        public int $employeeId,
        public string $name,
        public ?int $unitId,
        /** Current recorded membership, not proof of active account or historical membership. */
        public ?int $membershipId,
        /** Current recorded manager only; roster must independently validate eligibility. */
        public ?int $recordedManagerId,
    ) {}
}
