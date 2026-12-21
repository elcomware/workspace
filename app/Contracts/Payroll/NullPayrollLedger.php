<?php

namespace App\Contracts\Payroll;

final class NullPayrollLedger implements PayrollLedger
{
    public function awaitingApproval(int $organizationId): int
    {
        return 0;
    }

    public function postings(int $organizationId): array
    {
        return [];
    }
}
