<?php

namespace App\Support;

enum FinancialConfigurationKind: string
{
    case Tax = 'invoice_tax';
    case Payroll = 'payroll_parameter';

    public function table(): string
    {
        return match ($this) {
            self::Tax => 'invoice_tax_estimate_reviews',
            self::Payroll => 'payroll_estimate_reviews',
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::Tax => 'finance.manage',
            self::Payroll => 'payroll.manage',
        };
    }
}
