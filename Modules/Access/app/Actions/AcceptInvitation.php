<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Invitation;
use Modules\Access\Models\MemberProfile;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\InvitationAuthority;

final class AcceptInvitation
{
    public function __construct(private readonly AuditLogger $audit, private readonly InvitationAuthority $authority) {}

    public function handle(User $user, string $plainToken): Organization
    {
        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['token' => __('Verify your email address before accepting an invitation.')]);
        }

        $hash = hash('sha256', $plainToken);

        return DB::transaction(function () use ($user, $hash): Organization {
            $invitation = Invitation::query()
                ->with('inviter')
                ->where('token_hash', $hash)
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

            if (! $this->authority->permits($invitation->inviter, $invitation->organization_id, $invitation->role_id)) {
                throw ValidationException::withMessages(['token' => __('This invitation is no longer authorised.')]);
            }

            $organization = Organization::query()->findOrFail($invitation->organization_id);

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

            RoleAssignment::create([
                'organization_id' => $organization->id,
                'member_id' => $membership->id,
                'role_id' => $invitation->role_id,
                'unit_id' => null,
                'granted_by' => $invitation->invited_by,
                'starts' => now()->subMinute(),
                'ends' => null,
            ]);

            $invitation->update(['accepted_at' => now()]);

            $this->audit->record($organization, $membership, 'invitation.accepted', 'invitation', $invitation->id, [
                'role_id' => $invitation->role_id,
            ]);

            return $organization;
        });
    }
}
