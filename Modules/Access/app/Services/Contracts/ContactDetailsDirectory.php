<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\Access\PublicContact;
use Modules\Access\Models\OrganizationContact;
use Modules\Access\Services\ContactDetails;

final class ContactDetailsDirectory implements OrganizationContactDetails
{
    public function published(int $organizationId): ?PublicContact
    {
        $row = OrganizationContact::query()->where('organization_id', $organizationId)->first(['published']);
        if ($row === null) {
            return null;
        }
        $value = static fn (string $key): string => is_string($row->published[$key] ?? null) ? $row->published[$key] : '';

        return new PublicContact(
            organisation: $value('organisation'),
            address: $value('address'),
            phone: $value('phone'),
            email: $value('email'),
            linkedin: $value('linkedin'),
            github: $value('github'),
            whatsapp: $value('whatsapp'),
            facebook: $value('facebook'),
            instagram: $value('instagram'),
            youtube: $value('youtube'),
            x: $value('x'),
            socials: ContactDetails::socials($row->published),
        );
    }
}
