<?php

namespace Modules\Payroll\Services;

use App\Contracts\People\EmploymentTerm;
use Illuminate\Database\Eloquent\Collection;
use Modules\Payroll\Models\EmployeeBenefit;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRule;

/**
 * Evaluates one employment contract for a pay period: base pay, employee
 * benefits and whitelisted declarative pay rules (fixed or percent_of_base,
 * never user code). Employer contributions stay distinct from employee
 * deductions, and net = gross - deductions.
 */
final class PayCalculator
{
    /**
     * @return array{gross: float, deductions: float, net: float, contributions: float, cost: float, lines: list<array{component_id: int, rule_id: int|null, amount: float, base: float|null, rate: float|null}>}
     */
    public function calculate(int $organizationId, EmploymentTerm $term, string $starts, string $ends, float $bonus = 0.0): array
    {
        $base = $this->base($organizationId);
        $bonusComponent = null;
        if ($bonus > 0) {
            $bonusComponent = PayComponent::query()->firstOrCreate(
                ['organization_id' => $organizationId, 'code' => 'BONUS'],
                ['label' => 'Bonus', 'category' => 'earning', 'payer' => 'employer', 'taxable' => true],
            );
        }

        return $this->evaluate(
            $term, $base, $bonusComponent, $bonus,
            $this->benefits($organizationId, [$term->employeeId], $starts, $ends, $term->currency),
            $this->rules($organizationId, $starts, $ends),
        );
    }

    /**
     * Dashboard previews share the same inputs across the requested month. No global cache or write to the payroll ledger.
     *
     * @param  list<EmploymentTerm>  $terms
     * @return array<int, array{gross: float, deductions: float, net: float, contributions: float, cost: float, lines: list<array{component_id: int, rule_id: int|null, amount: float, base: float|null, rate: float|null}>}>
     */
    public function dashboardPreviews(int $organizationId, array $terms, string $starts, string $ends): array
    {
        if ($terms === []) {
            return [];
        }
        $base = PayComponent::query()->where('organization_id', $organizationId)->where('code', 'BASE')->first();
        $employeeIds = array_values(array_unique(array_map(static fn (EmploymentTerm $term): int => $term->employeeId, $terms)));
        $byEmployeeCurrency = [];
        foreach ($this->benefits($organizationId, $employeeIds, $starts, $ends) as $benefit) {
            $byEmployeeCurrency[$benefit->employee_id][$benefit->currency][] = $benefit;
        }
        $rules = $this->rules($organizationId, $starts, $ends);
        $out = [];
        foreach ($terms as $term) {
            $out[$term->contractId] = $this->evaluate($term, $base, null, 0.0, $byEmployeeCurrency[$term->employeeId][$term->currency] ?? [], $rules);
        }

        return $out;
    }

    private function base(int $organizationId): PayComponent
    {
        return PayComponent::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'code' => 'BASE'],
            ['label' => 'Base salary', 'category' => 'earning', 'payer' => 'employer', 'taxable' => true],
        );
    }

    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, EmployeeBenefit>
     */
    private function benefits(int $organizationId, array $employeeIds, string $starts, string $ends, ?string $currency = null): Collection
    {
        $query = EmployeeBenefit::query()
            ->where('organization_id', $organizationId)
            ->whereIn('employee_id', $employeeIds)
            ->where('starts', '<=', $ends)
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $starts));
        if ($currency !== null) {
            $query->where('currency', $currency);
        }

        return $query->with('component')->orderBy('id')->get();
    }

    /** @return Collection<int, PayRule> */
    private function rules(int $organizationId, string $starts, string $ends): Collection
    {
        return PayRule::query()
            ->where('organization_id', $organizationId)
            ->where('starts', '<=', $ends)
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $starts))
            ->with('component')->orderBy('id')->get();
    }

    /**
     * @param  iterable<EmployeeBenefit>  $benefits
     * @param  iterable<PayRule>  $rules
     * @return array{gross: float, deductions: float, net: float, contributions: float, cost: float, lines: list<array{component_id: int, rule_id: int|null, amount: float, base: float|null, rate: float|null}>}
     */
    private function evaluate(EmploymentTerm $term, ?PayComponent $base, ?PayComponent $bonusComponent, float $bonus, iterable $benefits, iterable $rules): array
    {
        $baseAmount = $term->basePay;
        $gross = $baseAmount + $bonus;
        $deductions = 0.0;
        $contributions = 0.0;
        $lines = $base === null ? [] : [['component_id' => $base->id, 'rule_id' => null, 'amount' => $baseAmount, 'base' => $baseAmount, 'rate' => null]];
        if ($bonusComponent !== null) {
            $lines[] = ['component_id' => $bonusComponent->id, 'rule_id' => null, 'amount' => $bonus, 'base' => null, 'rate' => null];
        }

        $apply = function (PayComponent $component, float $amount) use (&$gross, &$deductions, &$contributions): void {
            if ($component->category === 'earning') {
                $gross += $amount;
            } elseif ($component->category === 'deduction' && $component->payer === 'employee') {
                $deductions += $amount;
            } elseif ($component->category === 'employer_contribution') {
                $contributions += $amount;
            }
        };

        foreach ($benefits as $benefit) {
            $amount = (float) $benefit->amount;
            $lines[] = ['component_id' => $benefit->component_id, 'rule_id' => null, 'amount' => $amount, 'base' => null, 'rate' => null];
            $apply($benefit->component, $amount);
        }

        foreach ($rules as $rule) {
            $expr = $rule->expression;
            $kind = isset($expr['kind']) && is_string($expr['kind']) ? $expr['kind'] : '';
            $rate = null;
            if ($kind === 'fixed' && isset($expr['amount']) && is_numeric($expr['amount'])) {
                $amount = (float) $expr['amount'];
            } elseif ($kind === 'percent_of_base' && isset($expr['rate']) && is_numeric($expr['rate'])) {
                $rate = (float) $expr['rate'];
                $amount = round($baseAmount * ($rate / 100.0), 4);
            } else {
                continue;
            }
            $lines[] = ['component_id' => $rule->component_id, 'rule_id' => $rule->id, 'amount' => $amount, 'base' => $rate !== null ? $baseAmount : null, 'rate' => $rate];
            $apply($rule->component, $amount);
        }

        $net = round($gross - $deductions, 4);

        return [
            'gross' => round($gross, 4),
            'deductions' => round($deductions, 4),
            'net' => $net,
            'contributions' => round($contributions, 4),
            'cost' => round($gross + $contributions, 4),
            'lines' => $lines,
        ];
    }
}
