<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientProject;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\InvitedIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Models\PortalInvitation;
use Modules\Portal\Notifications\ClientContactInvitation;

final class PortalInvitations
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly ClientProjects $projects,
        private readonly ClientContacts $contacts,
        private readonly InvitedIdentity $identities,
        private readonly GrantPortalAccess $grants,
        private readonly PortalGrantEligibility $eligibility,
    ) {}

    /** @param array{project_id:int, contact_id:int, can_approve:bool, expires_at:?string} $data */
    public function issue(Organization $organization, Membership $actor, array $data): void
    {
        abort_unless($this->issuer($organization, $actor->id) !== null, 403);

        DB::transaction(function () use ($organization, $actor, $data): void {
            $project = $this->projects->find($organization->id, $data['project_id']);
            $contact = $this->contacts->find($organization->id, $data['contact_id']);
            if ($project === null || ! $project->clientAccess || $contact === null || $contact->accountId !== $project->accountId || $contact->email === null || trim($contact->email) === '') {
                throw ValidationException::withMessages(['contact_id' => __('Choose a contact with an email address on this shared project.')]);
            }

            if (! isset($this->eligibility->verifiedProjects($organization->id, [$project->id => $project->accountId])[$project->id])) {
                throw ValidationException::withMessages(['contact_id' => __('This contact cannot receive a client invitation.')]);
            }

            $email = Str::lower(trim($contact->email));
            $recipient = $this->identities->resolve($email, $contact->name);
            // All issue/redemption/revoke-grant paths lock the recipient first.
            $recipient = User::query()->lockForUpdate()->findOrFail($recipient->id);
            if (! $this->externalRecipient($organization->id, $email, $recipient)) {
                throw ValidationException::withMessages(['contact_id' => __('This contact cannot receive a client invitation.')]);
            }

            if ($this->hasActiveGrant($organization->id, $project->id, $recipient->id)) {
                throw ValidationException::withMessages(['contact_id' => __('This contact already has project access. Manage the existing grant in Client spaces.')]);
            }

            PortalInvitation::query()->where('organization_id', $organization->id)
                ->where('project_id', $project->id)
                ->where(fn ($query) => $query->where('contact_id', $contact->id)->orWhere('user_id', $recipient->id))
                ->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $token = bin2hex(random_bytes(32));
            $invite = PortalInvitation::create([
                'organization_id' => $organization->id, 'project_id' => $project->id,
                'contact_id' => $contact->id, 'user_id' => $recipient->id, 'invited_by' => $actor->id,
                'email' => $email, 'token_hash' => hash('sha256', $token),
                'can_approve' => $data['can_approve'], 'expires_at' => now()->addHours(48),
                'access_expires_at' => $data['expires_at'] === null ? null : Carbon::parse($data['expires_at']),
            ]);

            $this->audit->record($organization, $actor, 'portal.invitation.issued', 'portal_invitation', $invite->id, ['contact_id' => $invite->contact_id, 'project_id' => $invite->project_id]);
            $recipient->notify((new ClientContactInvitation($invite->id, $organization->name, $token))->locale(app()->getLocale()));
        });
    }

    public function revoke(Organization $organization, Membership $actor, int $id): void
    {
        abort_unless($this->issuer($organization, $actor->id) !== null, 403);

        DB::transaction(function () use ($organization, $actor, $id): void {
            $invite = PortalInvitation::query()->where('organization_id', $organization->id)
                ->whereNull('accepted_at')->whereNull('revoked_at')->lockForUpdate()->findOrFail($id);
            $invite->update(['revoked_at' => now()]);
            $this->audit->record($organization, $actor, 'portal.invitation.revoked', 'portal_invitation', $invite->id, ['project_id' => $invite->project_id]);
        });
    }

    /** @return array{invite:PortalInvitation,project:ClientProject}|null */
    public function preview(User $recipient, string $fingerprint): ?array
    {
        $invite = PortalInvitation::query()->where('token_hash', $fingerprint)->first();
        $project = $invite === null || ! $recipient->hasVerifiedEmail() ? null : $this->deliverableProject($invite, $recipient);

        return $invite === null || $project === null ? null : ['invite' => $invite, 'project' => $project];
    }

    public function accept(User $recipient, string $fingerprint, int $id): PortalAccess
    {
        return DB::transaction(function () use ($recipient, $fingerprint, $id): PortalAccess {
            $recipient = User::query()->lockForUpdate()->findOrFail($recipient->id);
            $invite = PortalInvitation::query()->whereKey($id)->where('token_hash', $fingerprint)
                ->where('user_id', $recipient->id)->lockForUpdate()->firstOrFail();
            abort_unless($recipient->hasVerifiedEmail() && $this->deliverableProject($invite, $recipient) !== null, 404);
            $organization = Organization::query()->findOrFail($invite->organization_id);
            $issuer = $this->issuer($organization, $invite->invited_by);
            abort_unless($issuer !== null, 404);

            // A concurrently created active grant is a conflict, never an accepted no-op.
            $grant = $this->grants->handle($organization, $issuer, [
                'project_id' => $invite->project_id, 'contact_id' => $invite->contact_id, 'user_id' => $recipient->id,
                'can_approve' => $invite->can_approve, 'expires_at' => $invite->access_expires_at?->toIso8601String(),
            ]);

            $invite->update(['accepted_at' => now()]);
            $this->audit->record($organization, $issuer, 'portal.invitation.accepted', 'portal_invitation', $invite->id, ['grant_id' => $grant->id, 'user_id' => $recipient->id]);

            return $grant;
        });
    }

    /** At send and acceptance, use current contact, sharing, issuer and identity, not queued metadata. */
    public function deliverableProject(PortalInvitation $invite, User $recipient): ?ClientProject
    {
        if (! $invite->isPending() || $invite->user_id !== $recipient->id
            || ! $this->externalRecipient($invite->organization_id, $invite->email, $recipient)
            || $this->hasActiveGrant($invite->organization_id, $invite->project_id, $recipient->id)) {
            return null;
        }

        $organization = Organization::query()->find($invite->organization_id);
        if ($organization === null || $this->issuer($organization, $invite->invited_by) === null) {
            return null;
        }

        $project = $this->projects->find($invite->organization_id, $invite->project_id);
        $contact = $this->contacts->find($invite->organization_id, $invite->contact_id);
        if ($project === null || ! $project->clientAccess || $contact === null
            || $contact->accountId !== $project->accountId || Str::lower(trim($contact->email ?? '')) !== $invite->email) {
            return null;
        }

        return isset($this->eligibility->verifiedProjects($invite->organization_id, [$project->id => $project->accountId])[$project->id]) ? $project : null;
    }

    private function issuer(Organization $organization, int $id): ?Membership
    {
        $actor = Membership::query()->where('organization_id', $organization->id)->where('status', 'active')->with('user')->find($id);

        return $actor !== null && $this->access->hasPermission($actor->user, $organization, 'portal.manage') ? $actor : null;
    }

    private function hasActiveGrant(int $organizationId, int $projectId, int $userId): bool
    {
        return PortalAccess::query()->where('organization_id', $organizationId)
            ->where('project_id', $projectId)->where('user_id', $userId)->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }

    private function externalRecipient(int $organizationId, string $email, User $recipient): bool
    {
        return Str::lower(trim($recipient->email)) === $email
            && Membership::query()->where('organization_id', $organizationId)->where('user_id', $recipient->id)->doesntExist();
    }
}
