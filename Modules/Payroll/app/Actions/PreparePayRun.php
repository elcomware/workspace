<?php

namespace Modules\Payroll\Actions;

use App\Contracts\Access\AccessControl;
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
        private readonly AccessControl $access,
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
            // Take child locks in a stable order. Never use an unlocked status
            // predicate or replace a voucher submitted while this request waited.
            $vouchers = Payslip::query()->where('organization_id', $organization->id)->where('run_id', $run->id)
                ->whereIntegerInRaw('contract_id', array_map(static fn (EmploymentTerm $term): int => $term->contractId, $terms))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('contract_id');
            $this->assertMayPrepare($organization, $actor);

            foreach ($terms as $term) {
                $voucher = $vouchers->get($term->contractId);
                if ($voucher !== null && ! in_array($voucher->status, ['draft', 'returned'], true)) {
                    continue;
                }
                $this->writePayslip($organization, $actor, $run, $term, $voucher, 0.0, ['status' => 'draft']);
            }

            $this->audit->record($organization, $actor, 'payroll.run.prepared', 'pay_run', $run->id, [
                'starts' => $starts,
                'ends' => $ends,
                'contracts_count' => count($terms),
            ]);

            return $run;
        });
    }

    /** Lock the scoped pay run inside its caller's transaction, opening it if needed. */
    public function openRun(Organization $organization, Membership $actor, string $starts, string $ends, string $currency): PayRun
    {
        $driver = DB::connection()->getDriverName();
        $lock = $driver === 'pgsql' ? 'for no key update' : true;
        $find = function () use ($organization, $starts, $ends, $currency, $driver, $lock): ?PayRun {
            $query = PayRun::query()->where('organization_id', $organization->id)->where('currency', $currency);
            // SQLite stores Eloquent date casts as text with a midnight time.
            // PostgreSQL's DATE can use the indexed comparison directly.
            if ($driver === 'sqlite') {
                $query->whereDate('starts', $starts)->whereDate('ends', $ends);
            } else {
                $query->where('starts', $starts)->where('ends', $ends);
            }

            return $query->lock($lock)->first();
        };
        $run = $find();
        if ($run instanceof PayRun) {
            return $run;
        }

        // A nonexistent run cannot be locked. Serialize first creation on its
        // stable parent, then check again before issuing a reference or approval.
        Organization::query()->whereKey($organization->id)->lock($lock)->firstOrFail(['id']);
        $this->assertMayPrepare($organization, $actor);
        $run = $find();
        if ($run instanceof PayRun) {
            return $run;
        }

        return PayRun::create([
            'organization_id' => $organization->id,
            'reference' => $this->numbers->next($organization->id, 'pay_run', $starts),
            'starts' => $starts,
            'ends' => $ends,
            'currency' => $currency,
            'status' => 'draft',
            'prepared_by' => $actor->id,
            'approval_id' => $this->approvals->open($organization, $actor, 'Pay run '.$starts.' to '.$ends.' ('.$currency.')'),
        ]);
    }

    public function assertMayPrepare(Organization $organization, Membership $actor): void
    {
        $user = $actor->user()->first();
        abort_unless($actor->organization_id === $organization->id && $user !== null && $this->access->hasPermission($user, $organization, 'payroll.manage'), 403);
    }

    /**
     * Persist the locked, editable voucher and its lines, or create the first
     * voucher for this contract while the parent run lock is held.
     *
     * @param  array<string, mixed>  $attributes  extra payslip columns (status, notes…)
     */
    public function writePayslip(Organization $organization, Membership $actor, PayRun $run, EmploymentTerm $term, ?Payslip $existing, float $bonus, array $attributes): Payslip
    {
        $pay = $this->calculator->calculate($organization->id, $term, $run->starts->toDateString(), $run->ends->toDateString(), $bonus);
        $payslip = $existing ?? new Payslip(['organization_id' => $organization->id, 'run_id' => $run->id, 'contract_id' => $term->contractId]);
        $payslip->fill($attributes + [
            'gross' => number_format($pay['gross'], 4, '.', ''),
            'deductions' => number_format($pay['deductions'], 4, '.', ''),
            'net' => number_format($pay['net'], 4, '.', ''),
            'bonus' => number_format($bonus, 4, '.', ''),
            'employer_cost' => number_format($pay['cost'], 4, '.', ''),
            'prepared_by' => $actor->id,
        ]);
        if ($payslip->reference === null) {
            $payslip->reference = $this->numbers->next($organization->id, 'payslip', $run->starts->toDateString());
        }
        $payslip->save();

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
