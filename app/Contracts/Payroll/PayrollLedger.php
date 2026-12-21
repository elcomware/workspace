<?php

namespace App\Contracts\Payroll;

use Illuminate\Container\Attributes\Bind;

/**
 * Payroll figures Finance books: vouchers awaiting a finance decision and
 * approved or paid vouchers to recognise as staff costs.
 * Implemented by the Payroll module.
 */
#[Bind(NullPayrollLedger::class)]
interface PayrollLedger
{
    /** Vouchers submitted to Finance and not yet decided. */
    public function awaitingApproval(int $organizationId): int;

    /** @return list<PayrollPosting> Approved and paid vouchers. */
    public function postings(int $organizationId): array;
}
