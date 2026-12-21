<?php

namespace Modules\Payroll\Services;

use App\Contracts\People\EmploymentTerm;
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
        $base = PayComponent::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'code' => 'BASE'],
            ['label' => 'Base salary', 'category' => 'earning', 'payer' => 'employer', 'taxable' => true],
        );
        $baseAmount = $term->basePay;
        $gross = $baseAmount + $bonus;
        $deductions = 0.0;
        $contributions = 0.0;
        $lines = [['component_id' => $base->id, 'rule_id' => null, 'amount' => $baseAmount, 'base' => $baseAmount, 'rate' => null]];
        if ($bonus > 0) {
            $bonusComponent = PayComponent::query()->firstOrCreate(
                ['organization_id' => $organizationId, 'code' => 'BONUS'],
                ['label' => 'Bonus', 'category' => 'earning', 'payer' => 'employer', 'taxable' => true],
            );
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

        $benefits = EmployeeBenefit::query()
            ->where('organization_id', $organizationId)
            ->where('employee_id', $term->employeeId)
            ->where('currency', $term->currency)
            ->where('starts', '<=', $ends)
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $starts))
            ->with('component')
            ->get();
        foreach ($benefits as $benefit) {
            $amount = (float) $benefit->amount;
            $lines[] = ['component_id' => $benefit->component_id, 'rule_id' => null, 'amount' => $amount, 'base' => null, 'rate' => null];
            $apply($benefit->component, $amount);
        }

        $rules = PayRule::query()
            ->where('organization_id', $organizationId)
            ->where('starts', '<=', $ends)
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $starts))
            ->with('component')
            ->get();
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
