<?php

namespace Modules\Payroll\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\People\EmploymentTerm;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipLine;

final class PayrollDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly EmploymentTerms $terms,
        private readonly MemberDirectory $members,
        private readonly PayCalculator $calculator,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $permissions = $this->access->effectivePermissionCodes($membership);
        $all = in_array('access.manage', $permissions, true);
        $canManage = $all || in_array('payroll.manage', $permissions, true);
        $finance = $all || in_array('finance.manage', $permissions, true);
        $privileged = $canManage || $finance;

        $terms = [];
        foreach ($this->terms->forOrganization($organization->id) as $term) {
            if ($privileged || $term->membershipId === $membership->id) {
                $terms[$term->contractId] = $term;
            }
        }
        $components = $privileged ? PayComponent::query()->where('organization_id', $organization->id)->orderBy('code')->get() : collect();
        $runQuery = PayRun::query()->where('organization_id', $organization->id)->orderByDesc('starts');
        if ($privileged) {
            $runQuery->with(['payslips.lines.component']);
        } else {
            // Published own payslips only, never draft or another employee's payroll.
            $runQuery->withWhereHas('payslips', fn ($query) => $query
                ->whereIn('contract_id', array_keys($terms))->whereIn('status', ['approved', 'paid'])->with('lines.component'));
        }
        $runs = $runQuery->get();
        $approvalStatuses = $privileged ? $this->approvals->statuses($organization->id, $runs->pluck('approval_id')->all()) : [];
        $names = $privileged ? $this->members->displayNames($organization->id) : [];

        $vouchers = [];
        foreach ($runs as $run) {
            foreach ($run->payslips as $p) {
                $term = $terms[$p->contract_id] ?? null;
                if (! $privileged && ($term?->membershipId !== $membership->id || ! in_array($p->status, ['approved', 'paid'], true))) {
                    continue;
                }
                $vouchers[] = [
                    'id' => (string) $p->id,
                    'period' => $run->starts->format('Y-m'),
                    'contract' => $p->contract_id,
                    'employeeMember' => $term?->membershipId,
                    'name' => $term !== null ? $term->employeeName : 'Former contract',
                    'role' => $term !== null ? $term->role : '',
                    'category' => $term !== null ? ucfirst(str_replace('_', ' ', $term->category)) : '',
                    'bonus' => round((float) $p->bonus, 2),
                    'notes' => $privileged ? (string) $p->notes : '',
                    'net' => round((float) $p->net, 2),
                    'cost' => $privileged ? round(max((float) $p->employer_cost, (float) $p->gross), 2) : 0.0,
                    'status' => ucfirst($p->status),
                    'createdBy' => $privileged ? $p->prepared_by : null,
                    'createdByName' => $p->prepared_by !== null ? ($names[$p->prepared_by] ?? '') : '',
                    'paidOn' => $p->paid_on?->toDateString() ?? '',
                    'reference' => (string) $p->payment_reference,
                    'comment' => $privileged ? (string) $p->comment : '',
                    'trail' => $privileged ? array_map(static fn (array $t): array => [
                        'by' => $names[$t['by']] ?? 'Member',
                        'at' => $t['at'],
                        'status' => ucfirst($t['status']),
                        'note' => $t['note'],
                    ], $p->trail ?? []) : [],
                    'lines' => $privileged ? $this->breakdown($p) : array_values(array_filter($this->breakdown($p), fn (array $line): bool => $line[2] === 'cash')),
                ];
            }
        }

        $now = now();
        $month = $now->format('Y-m');
        $previews = $privileged ? $this->calculator->dashboardPreviews($organization->id, array_values($terms), $month.'-01', date('Y-m-t', (int) strtotime($month.'-01'))) : [];
        $labels = $previews !== [] ? PayComponent::query()->where('organization_id', $organization->id)->get()->keyBy('id') : collect();

        return [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
            'components' => $components->map(static fn (PayComponent $c): array => [
                'id' => $c->id,
                'code' => $c->code,
                'label' => $c->label,
                'category' => $c->category,
                'payer' => $c->payer,
                'taxable' => $c->taxable,
            ])->values()->all(),
            'runs' => $privileged ? $runs->map(static function (PayRun $r) use ($approvalStatuses): array {
                $payslips = $r->payslips->map(static fn (Payslip $p): array => [
                    'id' => $p->id,
                    'gross' => (string) $p->gross,
                    'deductions' => (string) $p->deductions,
                    'net' => (string) $p->net,
                ])->values()->all();

                return [
                    'id' => $r->id,
                    'starts' => $r->starts->toDateString(),
                    'ends' => $r->ends->toDateString(),
                    'currency' => $r->currency,
                    'status' => $r->status,
                    'approval_status' => $approvalStatuses[$r->approval_id] ?? 'pending',
                    'total_gross' => number_format((float) $r->payslips->sum('gross'), 2, '.', ''),
                    'total_net' => number_format((float) $r->payslips->sum('net'), 2, '.', ''),
                    'payslips_count' => count($payslips),
                    'payslips' => $payslips,
                ];
            })->values()->all() : [],
            'vouchers' => $vouchers,
            'contracts' => $privileged ? array_values(array_map(fn (EmploymentTerm $t): array => [
                'id' => $t->contractId,
                'name' => $t->employeeName,
                'role' => $t->role,
                'member' => $t->membershipId,
                'category' => ucfirst(str_replace('_', ' ', $t->category)),
                'starts' => $t->starts,
                'ends' => $t->ends,
                'base' => $t->basePay,
                'preview' => $this->formatPreview($previews[$t->contractId], $labels),
            ], $terms)) : [],
            'me' => $membership->id,
            'stats' => [
                'components' => $components->count(),
                'runs' => $privileged ? $runs->count() : 0,
                'payslips' => count($vouchers),
            ],
            'canManage' => $canManage,
            'isFinance' => $finance,
            'today' => $now->toDateString(),
        ];
    }

    /**
     * The optional fourth field identifies a system label for display only.
     *
     * @return list<array{0: string, 1: float, 2: string, 3?: string}>
     */
    private function breakdown(Payslip $p): array
    {
        $rows = [];
        $earnings = [];
        $deductions = [];
        $employer = [];
        foreach ($p->lines as $line) {
            /** @var PayslipLine $line */
            $amount = round((float) $line->amount, 2);
            $c = $line->component;
            if ($c->code === 'BASE') {
                $rows[] = ['Monthly base', $amount, 'cash', 'monthly_base'];
            } elseif ($c->code === 'BONUS') {
                continue;
            } elseif ($c->category === 'earning') {
                $earnings[] = [$c->label, $amount, 'cash'];
            } elseif ($c->category === 'deduction' && $c->payer === 'employee') {
                $deductions[] = [$c->label, -$amount, 'cash'];
            } elseif ($c->category === 'employer_contribution') {
                $employer[] = [$c->label, $amount, 'employer'];
            }
        }

        return array_merge(
            $rows,
            $earnings,
            [['Bonus', round((float) $p->bonus, 2), 'cash', 'bonus'], ['Gross cash', round((float) $p->gross, 2), 'cash', 'gross_cash']],
            $deductions,
            [['Net pay', round((float) $p->net, 2), 'cash', 'net_pay']],
            $employer,
            [['Employer cost', round(max((float) $p->employer_cost, (float) $p->gross), 2), 'employer', 'employer_cost']],
        );
    }

    /**
     * @param  array{gross: float, deductions: float, net: float, contributions: float, cost: float, lines: list<array{component_id: int, rule_id: int|null, amount: float, base: float|null, rate: float|null}>}  $pay
     * @param  Collection<int, PayComponent>  $labels
     * @return array{gross: float, deductions: list<array{0: string, 1: float}>, net: float, employer: list<array{0: string, 1: float}>, cost: float}
     */
    private function formatPreview(array $pay, Collection $labels): array
    {
        $deductions = [];
        $employer = [];
        foreach ($pay['lines'] as $line) {
            $c = $labels->get($line['component_id']);
            if ($c === null) {
                continue;
            }
            if ($c->category === 'deduction' && $c->payer === 'employee') {
                $deductions[] = [$c->label, round($line['amount'], 2)];
            } elseif ($c->category === 'employer_contribution') {
                $employer[] = [$c->label, round($line['amount'], 2)];
            }
        }

        return ['gross' => round($pay['gross'], 2), 'deductions' => $deductions, 'net' => round($pay['net'], 2), 'employer' => $employer, 'cost' => round($pay['cost'], 2)];
    }
}
