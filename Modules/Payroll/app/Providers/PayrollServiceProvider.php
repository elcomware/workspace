<?php

namespace Modules\Payroll\Providers;

use App\Contracts\Calendar\AccountingYearEvidence;
use App\Contracts\Payroll\PayrollLedger;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Services\Contracts\PayrollAccountingYearEvidence;
use Modules\Payroll\Services\Contracts\PayslipPayrollLedger;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PayrollServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Payroll';

    protected string $nameLower = 'payroll';

    /** @var array<class-string, class-string> */
    public array $bindings = [
        PayrollLedger::class => PayslipPayrollLedger::class,
    ];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->tag([PayrollAccountingYearEvidence::class], AccountingYearEvidence::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'payslip' => Payslip::class,
        ]);
    }
}
