<?php

namespace Modules\People\Services\Contracts;

use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\People\ReviewStaffMember;
use Illuminate\Support\Facades\DB;

final class EmployeeReviewStaffDirectory implements ReviewStaffDirectory
{
    public function onDate(int $organizationId, string $date): array
    {
        // Latest effective assignment wins; a stable ID resolves equal start dates.
        // Future and expired contracts must not set the unit of a dated roster.
        $unit = DB::table('employment_contracts as c')
            ->join('positions as p', function ($join): void {
                $join->on('p.id', '=', 'c.position_id')
                    ->on('p.organization_id', '=', 'c.organization_id');
            })
            ->whereColumn('c.organization_id', 'e.organization_id')
            ->whereColumn('c.employee_id', 'e.id')
            ->where('c.starts', '<=', $date)
            ->where(fn ($query) => $query->whereNull('c.ends')->orWhere('c.ends', '>=', $date))
            ->orderByDesc('c.starts')
            ->orderByDesc('c.id')
            ->limit(1)
            ->select('p.unit_id');

        $today = $date === now()->toDateString();

        return array_values(DB::table('employees as e')
            ->where('e.organization_id', $organizationId)
            ->where('e.hired_on', '<=', $date)
            // left_on is the final employment date; include that day.
            ->where(fn ($query) => $query->whereNull('e.left_on')->orWhere('e.left_on', '>=', $date))
            ->select(['e.id', 'e.legal_name', 'e.member_id', 'e.manager_id'])
            ->selectSub($unit, 'unit_id')
            ->orderBy('e.legal_name')
            ->orderBy('e.id')
            ->get()
            ->map(fn (object $row): ReviewStaffMember => new ReviewStaffMember(
                employeeId: (int) $row->id,
                name: $row->legal_name,
                unitId: $row->unit_id === null ? null : (int) $row->unit_id,
                membershipId: $row->member_id === null ? null : (int) $row->member_id,
                recordedManagerId: $today && $row->manager_id !== null ? (int) $row->manager_id : null,
            ))
            ->all());
    }

    public function employeeIdsForMember(int $organizationId, int $membershipId, string $date, ?array $candidates = null): array
    {
        if ($candidates === []) {
            return [];
        }

        return array_values(DB::table('employees')->where('organization_id', $organizationId)->where('member_id', $membershipId)
            ->where('hired_on', '<=', $date)->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', $date))
            ->when($candidates !== null, fn ($q) => $q->whereIn('id', $candidates ?? []))
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }
}
