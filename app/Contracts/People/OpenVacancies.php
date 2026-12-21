<?php

namespace App\Contracts\People;

use Illuminate\Container\Attributes\Bind;

/**
 * Open positions shown on the public careers page, and applications sent to them.
 * Implemented by the People module.
 */
#[Bind(NullOpenVacancies::class)]
interface OpenVacancies
{
    /**
     * @return list<PublicVacancy>
     */
    public function published(string $organizationSlug): array;

    /**
     * Returns false when the vacancy is not open for applications.
     */
    public function apply(string $organizationSlug, int $vacancyId, VacancyApplicant $applicant): bool;
}
