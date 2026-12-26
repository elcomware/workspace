<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Invitation;
use Modules\Access\Models\Team;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\InvitationAuthority;

final class CreateInvitation
{
    public function __construct(private readonly AuditLogger $audit, private readonly InvitationAuthority $authority, private readonly AccessContext $access) {}

    /**
     * @param  array{email: string, role_id: int, expires_days?: int, unit_id?: int|null, team_id?: int|null}  $data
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

            $unitId = $data['unit_id'] ?? null;
            $teamId = $data['team_id'] ?? null;
            if (($unitId !== null && $teamId !== null)
                || ($unitId !== null && ! Unit::query()->where('organization_id', $organization->id)->whereKey($unitId)->exists())
                || ($teamId !== null && ! Team::query()->where('organization_id', $organization->id)->whereKey($teamId)->exists())) {
                throw ValidationException::withMessages(['scope' => __('Choose one scope within this organisation.')]);
            }
            if ($teamId !== null) {
                $this->access->lockGlobalPermission($organization, $actor, 'teams.manage');
            }
            $scoped = $unitId !== null || $teamId !== null;

            $email = Str::lower(trim($data['email']));
            if ($email === Str::lower((string) User::query()->whereKey($actor->user_id)->value('email'))) {
                throw ValidationException::withMessages(['email' => __('You cannot invite yourself.')]);
            }
            $previous = Invitation::query()->where('organization_id', $organization->id)->where('email', $email)
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->get();
            foreach ($previous as $existing) {
                if ($existing->invited_by !== $actor->id) {
                    $this->access->lockGlobalPermission($organization, $actor, 'access.staff_invitations.revoke');
                }
                $originalExpiry = $existing->expires_at->toISOString();
                $existing->update(['expires_at' => now()->subSecond()]);
                $this->audit->record($organization, $actor, 'invitation.superseded', 'invitation', $existing->id, ['original_expires_at' => $originalExpiry]);
            }

            $plainToken = bin2hex(random_bytes(32));
            $expiresDays = max(1, min(30, $data['expires_days'] ?? 7));

            $invitation = Invitation::create([
                'organization_id' => $organization->id,
                'email' => $email,
                'role_id' => $data['role_id'],
                'token_hash' => hash('sha256', $scoped ? bin2hex(random_bytes(32)) : $plainToken),
                'scoped_token_hash' => $scoped ? hash('sha256', $plainToken) : null,
                'unit_id' => $unitId,
                'team_id' => $teamId,
                'expires_at' => now()->addDays($expiresDays),
                'accepted_at' => null,
                'invited_by' => $actor->id,
            ]);

            $this->audit->record($organization, $actor, 'invitation.created', 'invitation', $invitation->id, [
                'email' => $invitation->email,
                'role_id' => $invitation->role_id,
                'unit_id' => $unitId,
                'team_id' => $teamId,
                'expires_at' => $invitation->expires_at->toISOString(),
            ]);

            return ['invitation' => $invitation, 'plainToken' => $plainToken];
        });
    }
}
