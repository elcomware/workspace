<?php

namespace Modules\Access\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Modules\Access\Services\AccessContext;
use Symfony\Component\HttpFoundation\Response;

final class ResolveOrganizationMembership
{
    public function __construct(private readonly AccessContext $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->route('organization');
        $user = $request->user();

        if (! $organization instanceof Organization || ! $user) {
            abort(404);
        }

        $membership = $this->access->activeMembership($user, $organization);
        if (! $membership) {
            abort(404);
        }

        $request->attributes->set('active_membership', $membership);

        return $next($request);
    }
}
