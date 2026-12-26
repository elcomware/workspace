<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Invitation;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\InvitationAuthority;

final class CreateInvitation
{
    public function __construct(private readonly AuditLogger $audit, private readonly InvitationAuthority $authority) {}

    /**
     * @param  array{email: string, role_id: int, expires_days?: int}  $data
     * @return array{invitation: Invitation, plainToken: string}
     */
    public function handle(Organization $organization, Membership $actor, array $data): array
    {
        return DB::transaction(function () use ($organization, $actor, $data): array {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();

            try {
                $this->authority->lockPermitted($organization, $actor, $data['role_id']);
            } catch (AuthorizationException) {
                throw ValidationException::withMessages(['role_id' => __('You cannot invite someone to this role.')]);
            }

            $email = Str::lower(trim($data['email']));
            Invitation::query()->where('organization_id', $organization->id)->where('email', $email)
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->update(['expires_at' => now()->subSecond()]);

            $plainToken = bin2hex(random_bytes(32));
            $expiresDays = max(1, min(30, $data['expires_days'] ?? 7));

            $invitation = Invitation::create([
                'organization_id' => $organization->id,
                'email' => $email,
                'role_id' => $data['role_id'],
                'token_hash' => hash('sha256', $plainToken),
                'expires_at' => now()->addDays($expiresDays),
                'accepted_at' => null,
                'invited_by' => $actor->id,
            ]);

            $this->audit->record($organization, $actor, 'invitation.created', 'invitation', $invitation->id, [
                'email' => $invitation->email,
                'role_id' => $invitation->role_id,
                'expires_at' => $invitation->expires_at->toISOString(),
            ]);

            return ['invitation' => $invitation, 'plainToken' => $plainToken];
        });
    }
}
