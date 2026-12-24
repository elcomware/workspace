<?php

namespace Modules\People\Services\Contracts;

use App\Contracts\Access\OrganizationLocations;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\People\OpenVacancies;
use App\Contracts\People\PublicVacancy;
use App\Contracts\People\VacancyApplicant;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Modules\People\Actions\OpenVacancy;
use Modules\People\Actions\SubmitApplication;
use Modules\People\Models\Vacancy;

/**
 * Exposes open vacancies to the public careers page and records applications.
 * Only candidate-facing fields leave the module.
 */
final class PublishedVacancies implements OpenVacancies
{
    public function __construct(
        private readonly SubmitApplication $submit,
        private readonly OrganizationUnits $units,
        private readonly OrganizationLocations $locations,
    ) {}

    public function published(string $organizationSlug): array
    {
        $organization = Organization::query()->where('slug', $organizationSlug)->first();

        if (! $organization instanceof Organization) {
            return [];
        }

        $vacancies = $this->open($organization)
            ->with(['position', 'stages.criteria'])
            ->orderBy('opens_at')
            ->get();

        $unitNames = [];
        foreach ($this->units->forOrganization($organization->id) as $unit) {
            $unitNames[$unit->id] = $unit->name;
        }

        $locations = [];
        foreach ($this->locations->forOrganization($organization->id) as $location) {
            $locations[$location->id] = $location->name;
        }

        $published = [];

        foreach ($vacancies as $vacancy) {
            $stages = [];
            $criteria = [];

            foreach ($vacancy->stages as $stage) {
                $stages[] = $stage->name;

                foreach ($stage->criteria as $criterion) {
                    if (! in_array($criterion->name, $criteria, true)) {
                        $criteria[] = $criterion->name;
                    }
                }
            }

            $published[] = new PublicVacancy(
                id: $vacancy->id,
                title: $vacancy->position->title,
                unit: $unitNames[$vacancy->position->unit_id] ?? '',
                location: $locations[$vacancy->location_id] ?? '',
                closing: $vacancy->closes_at?->toDateString(),
                description: $vacancy->position->description,
                stages: $stages,
                criteria: $criteria,
                standardStages: $stages === OpenVacancy::DEFAULT_STAGES,
            );
        }

        return $published;
    }

    public function apply(string $organizationSlug, int $vacancyId, VacancyApplicant $applicant): bool
    {
        $organization = Organization::query()->where('slug', $organizationSlug)->first();

        if (! $organization instanceof Organization) {
            return false;
        }

        $vacancy = $this->open($organization)->whereKey($vacancyId)->first();

        if (! $vacancy instanceof Vacancy || ! $vacancy->stages()->exists()) {
            return false;
        }

        $this->submit->handle($organization, $vacancy, [
            'full_name' => $applicant->name,
            'email' => $applicant->email,
            'phone' => $applicant->phone,
            'experience' => $applicant->experience,
            'portfolio' => $applicant->portfolio,
        ]);

        return true;
    }

    /** @return Builder<Vacancy> */
    private function open(Organization $organization)
    {
        return Vacancy::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'open')
            ->where('opens_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('closes_at')->orWhere('closes_at', '>=', now()->startOfDay()));
    }
}
