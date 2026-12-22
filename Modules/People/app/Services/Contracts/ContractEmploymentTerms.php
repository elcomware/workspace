<?php

namespace Modules\People\Services\Contracts;

use App\Contracts\People\EmploymentTerm;
use App\Contracts\People\EmploymentTerms;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** People's implementation of employment contracts for payroll. */
final class ContractEmploymentTerms implements EmploymentTerms
{
    public function forOrganization(int $organizationId): array
    {
        $terms = [];
        foreach ($this->query($organizationId)->orderBy('employees.legal_name')->orderBy('employment_contracts.starts')->get() as $row) {
            $terms[] = $this->term($row);
        }

        return $terms;
    }

    public function find(int $organizationId, int $contractId): ?EmploymentTerm
    {
        $row = $this->query($organizationId)->where('employment_contracts.id', $contractId)->first();

        return $row === null ? null : $this->term($row);
    }

    public function estimateChoices(int $organizationId): array
    {
        $choices = $this->query($organizationId)
            ->select(['employment_contracts.id', 'employees.legal_name', 'employment_contracts.starts', 'employment_contracts.ends',
                'employment_contracts.frequency', 'employment_contracts.currency'])
            ->orderBy('employees.legal_name')->orderBy('employment_contracts.id')->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->legal_name,
                'starts' => substr((string) $row->starts, 0, 10),
                'ends' => $row->ends === null ? null : substr((string) $row->ends, 0, 10),
                'currency' => (string) $row->currency,
                'frequency' => (string) $row->frequency,
            ])->all();

        return array_values($choices);
    }

    private function query(int $organizationId): Builder
    {
        return DB::table('employment_contracts')
            ->join('employees', 'employees.id', '=', 'employment_contracts.employee_id')
            ->leftJoin('positions', 'positions.id', '=', 'employment_contracts.position_id')
            ->where('employment_contracts.organization_id', $organizationId)
            ->select([
                'employment_contracts.id', 'employment_contracts.employee_id', 'employees.legal_name', 'employees.member_id',
                'positions.title', 'employment_contracts.category', 'employment_contracts.starts', 'employment_contracts.ends',
                'employment_contracts.base_pay', 'employment_contracts.frequency', 'employment_contracts.currency',
            ]);
    }

    private function term(object $row): EmploymentTerm
    {
        /** @var object{id: int|string, employee_id: int|string, legal_name: string, member_id: int|string|null, title: string|null, category: string, starts: string, ends: string|null, base_pay: string|float, frequency: string, currency: string} $row */
        return new EmploymentTerm(
            contractId: (int) $row->id,
            employeeId: (int) $row->employee_id,
            employeeName: (string) $row->legal_name,
            membershipId: $row->member_id !== null ? (int) $row->member_id : null,
            role: (string) ($row->title ?? ''),
            category: (string) $row->category,
            starts: substr((string) $row->starts, 0, 10),
            ends: $row->ends !== null ? substr((string) $row->ends, 0, 10) : null,
            basePay: (float) $row->base_pay,
            frequency: (string) $row->frequency,
            currency: (string) $row->currency,
            basePayExact: (string) $row->base_pay,
        );
    }
}
