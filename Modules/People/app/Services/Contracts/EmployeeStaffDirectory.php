<?php

namespace Modules\People\Services\Contracts;

use App\Contracts\People\StaffDirectory;
use App\Contracts\People\StaffMember;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Current employees for other modules: unit from the latest contract's
 * position, annual leave from this year's balance of an "annual" leave type.
 */
final class EmployeeStaffDirectory implements StaffDirectory
{
    public function forOrganization(int $organizationId): array
    {
        return array_values($this->query($organizationId)->orderBy('e.legal_name')->get()
            ->map(fn (object $row): StaffMember => $this->member($row))
            ->all());
    }

    public function find(int $organizationId, int $employeeId): ?StaffMember
    {
        $row = $this->query($organizationId)->where('e.id', $employeeId)->first();

        return $row === null ? null : $this->member($row);
    }

    public function forMembership(int $organizationId, int $membershipId): ?StaffMember
    {
        $row = $this->query($organizationId)->where('e.member_id', $membershipId)->first();

        return $row === null ? null : $this->member($row);
    }

    private function query(int $organizationId): Builder
    {
        $year = (int) now()->format('Y');

        $unit = DB::table('employment_contracts as c')
            ->join('positions as p', 'p.id', '=', 'c.position_id')
            ->join('units as u', 'u.id', '=', 'p.unit_id')
            ->whereColumn('c.employee_id', 'e.id')
            ->orderByDesc('c.starts')
            ->limit(1)
            ->select('u.name');

        $leave = DB::table('leave_balances as b')
            ->join('leave_types as t', 't.id', '=', 'b.leave_type_id')
            ->whereColumn('b.employee_id', 'e.id')
            ->where('b.year', $year)
            ->whereRaw('lower(t.name) like ?', ['%annual%'])
            ->selectRaw('sum(b.granted + b.carried)');

        return DB::table('employees as e')
            ->where('e.organization_id', $organizationId)
            ->whereNull('e.left_on')
            ->select(['e.id', 'e.legal_name', 'e.manager_id', 'e.member_id'])
            ->selectSub($unit, 'unit_name')
            ->selectSub($leave, 'leave_days');
    }

    private function member(object $row): StaffMember
    {
        /** @var object{id: int|string, legal_name: string, manager_id: int|string|null, member_id: int|string|null, unit_name: string|null, leave_days: string|float|null} $row */
        return new StaffMember(
            employeeId: (int) $row->id,
            name: $row->legal_name,
            unit: $row->unit_name,
            managerId: $row->manager_id === null ? null : (int) $row->manager_id,
            membershipId: $row->member_id === null ? null : (int) $row->member_id,
            annualLeaveDays: $row->leave_days === null ? null : (float) $row->leave_days,
        );
    }
}
