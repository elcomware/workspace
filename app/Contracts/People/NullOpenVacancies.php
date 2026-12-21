<?php

namespace App\Contracts\People;

final class NullOpenVacancies implements OpenVacancies
{
    public function published(string $organizationSlug): array
    {
        return [];
    }

    public function apply(string $organizationSlug, int $vacancyId, VacancyApplicant $applicant): bool
    {
        return false;
    }
}
