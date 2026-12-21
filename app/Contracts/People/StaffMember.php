<?php

namespace App\Contracts\People;

/**
 * One current colleague, as other modules may see them.
 */
final readonly class StaffMember
{
    public function __construct(
        public int $employeeId,
        public string $name,
        /** Department or unit of the current contract's position. */
        public ?string $unit,
        public ?int $managerId,
        /** Workspace membership of the colleague, when they have an account. */
        public ?int $membershipId,
        /** Annual leave granted for the current year, in days. */
        public ?float $annualLeaveDays,
    ) {}
}
