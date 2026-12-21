<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LocationSummary;
use App\Contracts\Access\OrganizationLocations;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;

/** Moves an employee to another position, location or manager. Access rights are not touched. */
final class UpdateEmployeeAssignment
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly OrganizationLocations $locations,
        private readonly UpdateEmployeeManager $manager,
    ) {}

    public function handle(Organization $organization, Membership $actor, Employee $employee, int $positionId, int $locationId, ?int $managerId): void
    {
        if ($employee->organization_id !== $organization->id) {
            abort(404);
        }
        if (! Position::query()->where('organization_id', $organization->id)->whereKey($positionId)->exists()) {
            throw ValidationException::withMessages(['position_id' => 'Selected position does not belong to this organisation.']);
        }
        $locationIds = array_map(static fn (LocationSummary $l): int => $l->id, $this->locations->forOrganization($organization->id));
        if (! in_array($locationId, $locationIds, true)) {
            throw ValidationException::withMessages(['location_id' => 'Selected location does not belong to this organisation.']);
        }

        DB::transaction(function () use ($organization, $actor, $employee, $positionId, $locationId, $managerId): void {
            $this->manager->handle($organization, $actor, $employee, $managerId);
            $employee->forceFill(['location_id' => $locationId])->save();
            $contract = EmploymentContract::query()->where('employee_id', $employee->id)->orderByDesc('starts')->orderByDesc('id')->first();
            if ($contract instanceof EmploymentContract) {
                $contract->update(['position_id' => $positionId]);
            } else {
                EmploymentContract::create([
                    'organization_id' => $organization->id,
                    'employee_id' => $employee->id,
                    'position_id' => $positionId,
                    'category' => 'permanent',
                    'starts' => $employee->hired_on->toDateString(),
                    'ends' => null,
                    'base_pay' => '0',
                    'frequency' => 'monthly',
                    'currency' => $organization->currency,
                    'signed_copy_id' => null,
                ]);
            }
            $this->audit->record($organization, $actor, 'people.employee.assignment_updated', 'employee', $employee->id, [
                'position_id' => $positionId,
                'location_id' => $locationId,
            ]);
        });
    }
}
