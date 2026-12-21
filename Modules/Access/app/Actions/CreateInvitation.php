<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Invitation;
use Modules\Access\Models\Role;
use Modules\Access\Services\AuditLogger;

final class CreateInvitation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{email: string, role_id: int, expires_days?: int}  $data
     * @return array{invitation: Invitation, plainToken: string}
     */
    public function handle(Organization $organization, Membership $actor, array $data): array
    {
        if (! Role::query()->where('organization_id', $organization->id)->whereKey($data['role_id'])->exists()) {
            throw ValidationException::withMessages(['role_id' => 'Role must belong to this organisation.']);
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresDays = max(1, min(30, $data['expires_days'] ?? 7));

        $invitation = Invitation::create([
            'organization_id' => $organization->id,
            'email' => Str::lower(trim($data['email'])),
            'role_id' => $data['role_id'],
            'token_hash' => $tokenHash,
            'expires_at' => now()->addDays($expiresDays),
            'accepted_at' => null,
            'invited_by' => $actor->id,
        ]);

        $this->audit->record($organization, $actor, 'invitation.created', 'invitation', $invitation->id, [
            'email' => $invitation->email,
            'role_id' => $invitation->role_id,
            'expires_at' => $invitation->expires_at->toISOString(),
        ]);

        return [
            'invitation' => $invitation,
            'plainToken' => $plainToken,
        ];
    }
}
