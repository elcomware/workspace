<?php

namespace App\Support\Access;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\Request;

/** Request-local global permission snapshot. Sensitive writes still lock current grant witnesses. */
final readonly class RequestPermissionSnapshot
{
    public function __construct(private AccessControl $access) {}

    /** @return list<string> */
    public function codes(Request $request, Organization $organization, Membership $actor): array
    {
        $user = $request->user();
        abort_unless($user !== null && $user->id === $actor->user_id && $actor->organization_id === $organization->id && $actor->status === 'active' && $user->hasVerifiedEmail(), 403);
        $snapshot = $request->attributes->get('workspace.explicit_permission_snapshot');
        if (is_array($snapshot) && ($snapshot['organization_id'] ?? null) === $organization->id && ($snapshot['membership_id'] ?? null) === $actor->id && is_array($snapshot['codes'] ?? null)) {
            return array_values(array_filter($snapshot['codes'], 'is_string'));
        }
        $codes = array_values($this->access->effectivePermissionCodes($actor));
        $request->attributes->set('workspace.explicit_permission_snapshot', ['organization_id' => $organization->id, 'membership_id' => $actor->id, 'codes' => $codes]);

        return $codes;
    }
}
