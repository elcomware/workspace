<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LocationSummary;
use App\Contracts\Access\OrganizationLocations;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\JobOffer;
use Modules\People\Models\OnboardingPlan;

final class HireAcceptedOffer
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly OrganizationLocations $locations,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * Idempotently converts an accepted job offer into exactly one employee,
     * an initial employment contract, and an onboarding plan.
     *
     * @param  array{
     *     staff_no?: string,
     *     location_id: int,
     *     base_pay: string|float|int,
     *     currency: string,
     *     hired_on: string,
     *     onboarding_owner_id: int,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, JobOffer $offer, array $data): Employee
    {
        return DB::transaction(function () use ($organization, $actor, $offer, $data): Employee {
            $lockedOffer = JobOffer::query()
                ->where('organization_id', $organization->id)
                ->whereKey($offer->id)
                ->with('application.candidate', 'application.vacancy')
                ->lockForUpdate()
                ->firstOrFail();

            $existing = Employee::query()
                ->where('organization_id', $organization->id)
                ->where('hire_offer_id', $lockedOffer->id)
                ->first();

            if ($existing instanceof Employee) {
                return $existing;
            }

            $locationIds = array_map(static fn (LocationSummary $location): int => $location->id, $this->locations->forOrganization($organization->id));
            if (! in_array($data['location_id'], $locationIds, true)) {
                throw ValidationException::withMessages(['location_id' => 'Selected location does not belong to this organisation.']);
            }

            if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['onboarding_owner_id'])->exists()) {
                throw ValidationException::withMessages(['onboarding_owner_id' => 'Onboarding owner must belong to this organisation.']);
            }

            $lockedOffer->forceFill([
                'status' => 'accepted',
                'accepted_at' => $lockedOffer->accepted_at ?? now(),
            ])->save();

            // Take the number only for the locked first hire, so retries and rollbacks do not consume it.
            // A legacy caller's staff_no is deliberately ignored; existing hires keep their original number.
            $employee = Employee::create([
                'organization_id' => $organization->id,
                'member_id' => null,
                'hire_offer_id' => $lockedOffer->id,
                'staff_no' => $this->numbers->next($organization->id, 'employee', $data['hired_on']),
                'legal_name' => $lockedOffer->application->candidate->full_name,
                'manager_id' => null,
                'location_id' => $data['location_id'],
                'hired_on' => $data['hired_on'],
                'left_on' => null,
            ]);

            EmploymentContract::create([
                'organization_id' => $organization->id,
                'employee_id' => $employee->id,
                'position_id' => $lockedOffer->application->vacancy->position_id,
                'category' => 'permanent',
                'starts' => $data['hired_on'],
                'ends' => null,
                'base_pay' => number_format((float) $data['base_pay'], 4, '.', ''),
                'frequency' => 'monthly',
                'currency' => Str::upper(trim($data['currency'])),
                'signed_copy_id' => null,
            ]);

            OnboardingPlan::create([
                'organization_id' => $organization->id,
                'employee_id' => $employee->id,
                'owner_id' => $data['onboarding_owner_id'],
                'starts' => $data['hired_on'],
                'ends' => null,
                'status' => 'active',
            ]);

            $this->audit->record($organization, $actor, 'people.offer.hired', 'employee', $employee->id, [
                'job_offer_id' => $lockedOffer->id,
                'staff_no' => $employee->staff_no,
            ]);

            return $employee;
        });
    }
}
