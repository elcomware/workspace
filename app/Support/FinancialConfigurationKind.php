<?php

namespace App\Support;

enum FinancialConfigurationKind: string
{
    case Tax = 'invoice_tax';
    case Payroll = 'payroll_parameter';
    case PayrollEmployer = 'payroll_employer';

    public function table(): string
    {
        return match ($this) {
            self::Tax => 'invoice_tax_estimate_reviews',
            self::Payroll => 'payroll_estimate_reviews',
            self::PayrollEmployer => 'payroll_estimate_employer_reviews',
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::Tax => 'finance.manage',
            self::Payroll => 'payroll.manage',
            self::PayrollEmployer => 'access.manage',
        };
    }
}
