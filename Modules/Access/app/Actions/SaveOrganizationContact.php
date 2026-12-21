<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\OrganizationContact;
use Modules\Access\Services\ContactDetails;

final class SaveOrganizationContact
{
    public function __construct(
        private readonly ContactDetails $details,
        private readonly AuditTrail $audit,
    ) {}

    /** @param array<array-key, mixed> $values */
    public function handle(Organization $organization, Membership $actor, array $values, bool $publish): OrganizationContact
    {
        $contact = $this->details->normalise($values, $organization);
        $problem = $this->details->issue($contact);
        if ($problem !== null) {
            throw ValidationException::withMessages(['contact' => $problem]);
        }

        $current = $this->details->current($organization);
        $row = OrganizationContact::query()->firstOrNew(['organization_id' => $organization->id]);
        $row->fill([
            'draft' => $contact,
            'published' => $publish ? $contact : $current['published'],
            'updated_by' => $actor->id,
            'published_at' => $publish ? now() : $row->published_at,
        ])->save();

        $this->audit->record($organization, $actor, $publish ? 'contact.published' : 'contact.drafted', 'organization_contact', $row->id, $contact);

        return $row;
    }
}
