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
use Modules\Access\Models\MemberProfile;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\InvitationAuthority;

final class AcceptInvitation
{
    public function __construct(private readonly AuditLogger $audit, private readonly InvitationAuthority $authority, private readonly AccessContext $access, private readonly AssignTeamMember $assignTeam) {}

    public function handle(User $user, string $plainToken): Organization
    {
        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['token' => __('Verify your email address before accepting an invitation.')]);
        }

        $hash = hash('sha256', $plainToken);

        return DB::transaction(function () use ($user, $hash): Organization {
            $lookup = Invitation::query()->matchingToken($hash)->first(['organization_id', 'email']);
            if ($lookup === null || Str::lower($lookup->email) !== Str::lower($user->email)) {
                throw ValidationException::withMessages(['token' => __('This invitation link is invalid.')]);
            }
            $organization = Organization::query()->whereKey($lookup->organization_id)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($user->id)->sharedLock()->firstOrFail();
            if (! $user->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['token' => __('Verify your email address before accepting an invitation.')]);
            }
            $invitation = Invitation::query()
                ->where('organization_id', $organization->id)->with('inviter')
                ->matchingToken($hash)
                ->lockForUpdate()
                ->first();

            if (! $invitation || Str::lower($invitation->email) !== Str::lower($user->email)) {
                throw ValidationException::withMessages(['token' => __('This invitation link is invalid.')]);
            }

            if ($invitation->accepted_at !== null) {
                throw ValidationException::withMessages(['token' => __('This invitation has already been accepted.')]);
            }

            if ($invitation->revoked_at !== null) {
                throw ValidationException::withMessages(['token' => __('This invitation has been revoked.')]);
            }

            if ($invitation->expires_at->isPast()) {
                throw ValidationException::withMessages(['token' => __('This invitation has expired.')]);
            }

            try {
                if (! $invitation->inviter instanceof Membership || $invitation->inviter->user_id === $user->id) {
                    throw new AuthorizationException;
                }
                $this->authority->lockPermitted($organization, $invitation->inviter, $invitation->role_id);
                if ($invitation->team_id !== null) {
                    $this->access->lockGlobalPermission($organization, $invitation->inviter, 'teams.manage');
                }
            } catch (AuthorizationException) {
                throw ValidationException::withMessages(['token' => __('This invitation is no longer authorised.')]);
            }

            $membership = Membership::query()->lockForUpdate()->firstOrCreate(
                [
                    'organization_id' => $organization->id,
                    'user_id' => $user->id,
                ],
                [
                    'status' => 'active',
                ],
            );

            if ($membership->status === 'suspended') {
                throw ValidationException::withMessages(['token' => __('This invitation cannot restore a suspended membership.')]);
            }

            if ($membership->status !== 'active') {
                $membership->update(['status' => 'active']);
            }

            MemberProfile::query()->firstOrCreate(
                [
                    'organization_id' => $organization->id,
                    'member_id' => $membership->id,
                ],
                [
                    'display_name' => Str::limit($user->name, 120, ''),
                    'theme' => 'light',
                    'notify' => ['approvals' => true, 'invitations' => true],
                ],
            );

            if ($invitation->team_id !== null) {
                $team = Team::query()->where('organization_id', $organization->id)->whereKey($invitation->team_id)->lockForUpdate()->firstOrFail();
                $teamMembership = TeamMember::query()->where('organization_id', $organization->id)->where('team_id', $team->id)->where('member_id', $membership->id)->where(fn ($query) => $query->whereNull('ends')->orWhere('ends', '>=', now()->toDateString()))->lockForUpdate()->first();
                if ($teamMembership !== null && $teamMembership->starts->gt(now())) {
                    throw ValidationException::withMessages(['token' => __('This team already has a scheduled membership.')]);
                }
                if ($teamMembership === null) {
                    $this->assignTeam->handle($organization, $invitation->inviter, $team, ['member_id' => $membership->id, 'starts' => now()->toDateString()]);
                }
            }
            $existing = RoleAssignment::query()->where('organization_id', $organization->id)->where('member_id', $membership->id)->where('role_id', $invitation->role_id)->where('unit_id', $invitation->unit_id)->where('team_id', $invitation->team_id)->where(fn ($query) => $query->whereNull('ends')->orWhere('ends', '>', now()))->lockForUpdate()->first();
            if ($existing !== null && $existing->starts->gt(now())) {
                throw ValidationException::withMessages(['token' => __('This role already has a scheduled assignment.')]);
            }
            if ($existing === null) {
                RoleAssignment::create([
                    'organization_id' => $organization->id,
                    'member_id' => $membership->id,
                    'role_id' => $invitation->role_id,
                    'unit_id' => $invitation->unit_id,
                    'team_id' => $invitation->team_id,
                    'granted_by' => $invitation->invited_by,
                    'starts' => now(),
                    'ends' => null,
                ]);
            }

            $invitation->update(['accepted_at' => now()]);

            $this->audit->record($organization, $membership, 'invitation.accepted', 'invitation', $invitation->id, [
                'role_id' => $invitation->role_id,
                'unit_id' => $invitation->unit_id,
                'team_id' => $invitation->team_id,
            ]);

            return $organization;
        });
    }
}
