<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Employee;

final class UpdateEmployeeManager
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Prevents self-management and circular reporting chains via ancestor walk.
     */
    public function handle(Organization $organization, Membership $actor, Employee $employee, ?int $managerId): Employee
    {
        if ($employee->organization_id !== $organization->id) {
            abort(404);
        }

        if ($managerId !== null) {
            if ($managerId === $employee->id) {
                throw ValidationException::withMessages(['manager_id' => 'An employee cannot report to themselves.']);
            }

            $managers = Employee::query()
                ->where('organization_id', $organization->id)
                ->pluck('manager_id', 'id');

            if (! $managers->has($managerId)) {
                throw ValidationException::withMessages(['manager_id' => 'Selected manager does not belong to this organisation.']);
            }

            $cursor = $managerId;
            $visited = [];
            while ($cursor !== null) {
                if ($cursor === $employee->id) {
                    throw ValidationException::withMessages(['manager_id' => 'This change would create a circular reporting line.']);
                }
                if (isset($visited[$cursor])) {
                    break;
                }
                $visited[$cursor] = true;
                $next = $managers->get($cursor);
                $cursor = is_numeric($next) ? (int) $next : null;
            }
        }

        return DB::transaction(function () use ($organization, $actor, $employee, $managerId): Employee {
            $employee->forceFill(['manager_id' => $managerId])->save();

            $this->audit->record($organization, $actor, 'people.employee.manager_updated', 'employee', $employee->id, [
                'manager_id' => $managerId,
            ]);

            return $employee;
        });
    }
}
