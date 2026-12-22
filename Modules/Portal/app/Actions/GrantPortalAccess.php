<?php

namespace Modules\Portal\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Models\PortalAccess;

final class GrantPortalAccess
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ClientProjects $projects,
        private readonly ClientContacts $contacts,
    ) {}

    /**
     * @param  array{
     *     project_id: int,
     *     contact_id: int,
     *     user_id: int,
     *     can_approve: bool,
     *     expires_at: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): PortalAccess
    {
        $project = $this->projects->find($organization->id, $data['project_id']);
        if ($project === null) {
            throw ValidationException::withMessages(['project_id' => 'Selected project does not belong to this organisation.']);
        }

        $contact = $this->contacts->find($organization->id, $data['contact_id']);
        if ($contact === null || $contact->accountId !== $project->accountId) {
            throw ValidationException::withMessages(['contact_id' => 'Select a contact for the project account.']);
        }

        if (! User::query()->whereKey($data['user_id'])->exists()) {
            throw ValidationException::withMessages(['user_id' => 'Selected user does not exist.']);
        }

        $expiresAt = $data['expires_at'] !== null && trim($data['expires_at']) !== ''
            ? Carbon::parse($data['expires_at'])
            : null;

        return DB::transaction(function () use ($organization, $actor, $data, $expiresAt): PortalAccess {
            User::query()->lockForUpdate()->findOrFail($data['user_id']);
            $access = PortalAccess::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'project_id' => $data['project_id'],
                    'user_id' => $data['user_id'],
                ],
                [
                    'contact_id' => $data['contact_id'],
                    'can_approve' => $data['can_approve'],
                    'expires_at' => $expiresAt,
                    'revoked_at' => null,
                ],
            );

            $this->audit->record($organization, $actor, 'portal.access.granted', 'portal_access', $access->id, [
                'project_id' => $access->project_id,
                'user_id' => $access->user_id,
                'can_approve' => $access->can_approve,
            ]);

            return $access;
        });
    }
}
