<?php

namespace App\Contracts\People;

/**
 * One employment contract as payroll may see it.
 */
final readonly class EmploymentTerm
{
    public function __construct(
        public int $contractId,
        public int $employeeId,
        public string $employeeName,
        /** Workspace membership of the employee, when they have an account. */
        public ?int $membershipId,
        /** Position title, e.g. "Senior Product Designer". */
        public string $role,
        /** Contract category: permanent, fixed_term… */
        public string $category,
        public string $starts,
        public ?string $ends,
        public float $basePay,
        public string $frequency,
        public string $currency,
        /** Persisted decimal base for estimate-only consumers; legacy float retained above. */
        public ?string $basePayExact = null,
    ) {}

    /** Whether the contract covers any day of the month "Y-m". */
    public function covers(string $month): bool
    {
        return substr($this->starts, 0, 7) <= $month
            && ($this->ends === null || substr($this->ends, 0, 7) >= $month);
    }
}
