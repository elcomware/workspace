<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

/**
 * The organisation's published public contact details (Settings › Organisation).
 * Websites, proposals, invoices and letterheads read these.
 * Implemented by the Access module.
 */
#[Bind(NullOrganizationContactDetails::class)]
interface OrganizationContactDetails
{
    public function published(int $organizationId): ?PublicContact;
}
