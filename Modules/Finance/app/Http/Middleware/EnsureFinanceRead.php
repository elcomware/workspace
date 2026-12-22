<?php

namespace Modules\Finance\Http\Middleware;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureFinanceRead
{
    public function __construct(private readonly AccessControl $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->route('organization');
        $membership = $request->attributes->get('active_membership');
        abort_unless($organization instanceof Organization && $membership instanceof Membership && $membership->organization_id === $organization->id, 404);

        $snapshot = $request->attributes->get('workspace.explicit_permission_snapshot');
        $permissions = is_array($snapshot)
            && ($snapshot['organization_id'] ?? null) === $organization->id
            && ($snapshot['membership_id'] ?? null) === $membership->id
            && is_array($snapshot['codes'] ?? null)
            ? $snapshot['codes']
            : $this->access->effectivePermissionCodes($membership);
        abort_unless(in_array('finance.manage', $permissions, true) || in_array('access.manage', $permissions, true), 403);

        return $next($request);
    }
}
