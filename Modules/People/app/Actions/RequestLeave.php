<?php

namespace Modules\People\Actions;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Employee;
use Modules\People\Models\LeaveRequest;
use Modules\People\Models\LeaveType;

final class RequestLeave
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly Approvals $approvals,
    ) {}

    /** @param array{employee_id: int, leave_type_id: int, starts: string, ends: string, days: string|float|int} $data */
    public function handle(Organization $organization, Membership $actor, array $data): LeaveRequest
    {
        $employee = Employee::query()->where('organization_id', $organization->id)->whereKey($data['employee_id'])->first();
        if (! $employee instanceof Employee) {
            throw ValidationException::withMessages(['employee_id' => 'Employee does not belong to this organisation.']);
        }
        if (! LeaveType::query()->where('organization_id', $organization->id)->whereKey($data['leave_type_id'])->exists()) {
            throw ValidationException::withMessages(['leave_type_id' => 'Leave type does not belong to this organisation.']);
        }

        $starts = Carbon::parse($data['starts'])->toDateString();
        $ends = Carbon::parse($data['ends'])->toDateString();
        if ($ends < $starts) {
            throw ValidationException::withMessages(['ends' => 'Leave end date must be on or after the start date.']);
        }

        $span = Carbon::parse($starts)->diffInDays(Carbon::parse($ends)) + 1;
        $days = number_format((float) $data['days'], 6, '.', '');
        if ((float) $days <= 0 || (float) $days > $span) {
            throw ValidationException::withMessages(['days' => 'Check the number of days between these dates.']);
        }

        return DB::transaction(function () use ($organization, $actor, $employee, $data, $starts, $ends, $days): LeaveRequest {
            // Serialize overlapping requests for the same employee.
            Employee::query()->where('organization_id', $organization->id)->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $overlaps = LeaveRequest::query()->where('organization_id', $organization->id)
                ->where('employee_id', $employee->id)->where('starts', '<=', $ends)->where('ends', '>=', $starts)->get(['approval_id']);
            $statuses = $this->approvals->statuses($organization->id, $overlaps->pluck('approval_id')->all());
            if ($overlaps->contains(fn (LeaveRequest $leave): bool => ! in_array($statuses[$leave->approval_id] ?? 'pending', ['rejected', 'declined', 'cancelled'], true))) {
                throw ValidationException::withMessages(['starts' => 'There is already a leave request for these dates.']);
            }

            $approvalId = $this->approvals->open($organization, $actor, 'Leave request: '.$employee->legal_name.' ('.$starts.' to '.$ends.')');

            $leave = LeaveRequest::create([
                'organization_id' => $organization->id,
                'employee_id' => $employee->id,
                'leave_type_id' => $data['leave_type_id'],
                'starts' => $starts,
                'ends' => $ends,
                'days' => $days,
                'approval_id' => $approvalId,
                'letter_id' => null,
            ]);

            $this->audit->record($organization, $actor, 'people.leave.requested', 'leave_request', $leave->id, [
                'employee_id' => $employee->id,
                'approval_id' => $approvalId,
            ]);

            return $leave;
        });
    }
}
