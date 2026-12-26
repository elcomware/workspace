<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Modules\Portal\Queries\ClientAccountRegister;

final readonly class ClientSecurityAuthority
{
    public function __construct(private AccessControl $access, private ClientAccountRegister $register) {}

    public function lockActor(Organization $organization, Membership $actor): void
    {
        foreach (['access.client_accounts.view', 'access.client_security.view', 'access.client_security.request_reset'] as $permission) {
            $this->access->lockGlobalPermission($organization, $actor, $permission);
        }
    }

    public function associated(Organization $organization, int $userId): bool
    {
        return $this->register->hasAssociation($organization, $userId);
    }

    public function external(Organization $organization, Membership $actor, int $userId): bool
    {
        return $userId !== $actor->user_id && Membership::query()->where('organization_id', $organization->id)->where('user_id', $userId)->doesntExist();
    }

    /** Checked after tenant and actor proof. A request supplies no email address. */
    public function verifiedRecipient(Organization $organization, Membership $actor, int $userId): ?User
    {
        if (! $this->associated($organization, $userId) || ! $this->external($organization, $actor, $userId)) {
            return null;
        }

        return User::query()->whereKey($userId)->whereNotNull('email_verified_at')->sharedLock()->first();
    }
}
