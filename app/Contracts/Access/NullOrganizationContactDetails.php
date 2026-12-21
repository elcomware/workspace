<?php

namespace App\Contracts\Access;

final class NullOrganizationContactDetails implements OrganizationContactDetails
{
    public function published(int $organizationId): ?PublicContact
    {
        return null;
    }
}
