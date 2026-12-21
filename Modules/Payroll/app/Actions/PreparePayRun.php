<?php

namespace Modules\Payroll\Actions;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\People\EmploymentTerm;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipLine;
use Modules\Payroll\Services\PayCalculator;

final class PreparePayRun
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly Approvals $approvals,
        private readonly EmploymentTerms $terms,
        private readonly PayCalculator $calculator,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * Prepares a pay run with one payslip per employment contract active in the period.
     *
     * @param  array{starts: string, ends: string, currency: string}  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): PayRun
    {
        $starts = Carbon::parse($data['starts'])->toDateString();
        $ends = Carbon::parse($data['ends'])->toDateString();
        $currency = Str::upper(trim($data['currency']));

        if ($ends < $starts) {
            throw ValidationException::withMessages(['ends' => 'Pay run end date must be on or after the start date.']);
        }

        return DB::transaction(function () use ($organization, $actor, $starts, $ends, $currency): PayRun {
            $run = $this->openRun($organization, $actor, $starts, $ends, $currency);
            $terms = array_filter(
                $this->terms->forOrganization($organization->id),
                static fn (EmploymentTerm $t): bool => $t->currency === $currency && $t->starts <= $ends && ($t->ends === null || $t->ends >= $starts),
            );
            foreach ($terms as $term) {
                $locked = Payslip::query()->where('organization_id', $organization->id)->where('run_id', $run->id)
                    ->where('contract_id', $term->contractId)->whereNotIn('status', ['draft', 'returned'])->exists();
                if ($locked) {
                    continue;
                }
                $this->writePayslip($organization, $actor, $run, $term, 0.0, ['status' => 'draft']);
            }

            $this->audit->record($organization, $actor, 'payroll.run.prepared', 'pay_run', $run->id, [
                'starts' => $starts,
                'ends' => $ends,
                'contracts_count' => count($terms),
            ]);

            return $run;
        });
    }

    /** The organisation's pay run for the period, opened with an approval request when new. */
    public function openRun(Organization $organization, Membership $actor, string $starts, string $ends, string $currency): PayRun
    {
        $run = PayRun::query()->where('organization_id', $organization->id)
            ->where('starts', $starts)->where('ends', $ends)->where('currency', $currency)->first();
        if ($run instanceof PayRun) {
            return $run;
        }

        return DB::transaction(fn (): PayRun => PayRun::create([
            'organization_id' => $organization->id,
            'reference' => $this->numbers->next($organization->id, 'pay_run', $starts),
            'starts' => $starts,
            'ends' => $ends,
            'currency' => $currency,
            'status' => 'draft',
            'prepared_by' => $actor->id,
            'approval_id' => $this->approvals->open($organization, $actor, 'Pay run '.$starts.' to '.$ends.' ('.$currency.')'),
        ]));
    }

    /**
     * Creates or recalculates one contract's payslip in a run.
     *
     * @param  array<string, mixed>  $attributes  extra payslip columns (status, notes…)
     */
    public function writePayslip(Organization $organization, Membership $actor, PayRun $run, EmploymentTerm $term, float $bonus, array $attributes): Payslip
    {
        $pay = $this->calculator->calculate($organization->id, $term, $run->starts->toDateString(), $run->ends->toDateString(), $bonus);
        $payslip = Payslip::query()->firstOrNew(['organization_id' => $organization->id, 'run_id' => $run->id, 'contract_id' => $term->contractId]);
        $payslip->fill($attributes + [
            'gross' => number_format($pay['gross'], 4, '.', ''),
            'deductions' => number_format($pay['deductions'], 4, '.', ''),
            'net' => number_format($pay['net'], 4, '.', ''),
            'bonus' => number_format($bonus, 4, '.', ''),
            'employer_cost' => number_format($pay['cost'], 4, '.', ''),
            'prepared_by' => $actor->id,
        ]);
        DB::transaction(function () use ($payslip, $organization, $run): void {
            if ($payslip->reference === null) {
                $payslip->reference = $this->numbers->next($organization->id, 'payslip', $run->starts->toDateString());
            }
            $payslip->save();
        });

        PayslipLine::query()->where('organization_id', $organization->id)->where('payslip_id', $payslip->id)->delete();
        foreach ($pay['lines'] as $line) {
            PayslipLine::create([
                'organization_id' => $organization->id,
                'payslip_id' => $payslip->id,
                'component_id' => $line['component_id'],
                'rule_id' => $line['rule_id'],
                'amount' => number_format($line['amount'], 4, '.', ''),
                'base' => $line['base'] !== null ? number_format($line['base'], 4, '.', '') : null,
                'rate' => $line['rate'] !== null ? number_format($line['rate'], 6, '.', '') : null,
            ]);
        }

        return $payslip;
    }
}
