<?php

namespace Modules\Payroll\Services\Contracts;

use App\Contracts\Payroll\PayrollLedger;
use App\Contracts\Payroll\PayrollPosting;
use Modules\Payroll\Models\Payslip;

/** Payroll's implementation of the vouchers Finance books. */
final class PayslipPayrollLedger implements PayrollLedger
{
    public function awaitingApproval(int $organizationId): int
    {
        return Payslip::query()->where('organization_id', $organizationId)->where('status', 'submitted')->count();
    }

    public function postings(int $organizationId): array
    {
        $postings = [];
        $payslips = Payslip::query()->where('organization_id', $organizationId)->whereIn('status', ['approved', 'paid'])->with('run')->orderBy('id')->get();
        foreach ($payslips as $p) {
            $postings[] = new PayrollPosting(
                id: 'PAY-'.$p->id,
                period: $p->run->starts->format('Y-m'),
                net: round((float) $p->net, 2),
                cost: round(max((float) $p->employer_cost, (float) $p->gross), 2),
                approvedOn: $p->approved_on?->toDateString(),
                paidOn: $p->paid_on?->toDateString(),
                reference: $p->payment_reference,
            );
        }

        return $postings;
    }
}
