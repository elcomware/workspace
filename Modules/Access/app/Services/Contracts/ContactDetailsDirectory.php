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

        // Setup examples remain editable in the staff record, never presented as usable public contacts.
        $address = array_map(static fn (string $line): string => trim((string) preg_replace('/^\[(?:Street address|PO Box)\](?:[ \t]*·[ \t]*|$)/u', '', trim($line))), preg_split('/\R/u', $value('address')) ?: []);
        $phone = $value('phone');
        $email = $value('email');

        return new PublicContact(
            organisation: $value('organisation'),
            address: implode("\n", array_filter($address, static fn (string $line): bool => $line !== '')),
            phone: $phone === '+228 XX XX XX XX' ? '' : $phone,
            email: str_ends_with(strtolower($email), '.example') ? '' : $email,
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
