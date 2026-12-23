<?php

namespace App\Support;

use Illuminate\Http\Request;

final class WorkspaceIngressPolicy
{
    public static function configured(mixed $declared): bool
    {
        if (config('workspace.ingress_topology') !== $declared) {
            return false;
        }

        return $declared === 'direct'
            || ($declared === 'tunnel'
                && config('workspace.tunnel_transport') === 'normalized-fastcgi'
                && in_array(config('trustedproxy.proxies'), [null, []], true));
    }

    public static function acceptsNormalizedTransport(Request $request): bool
    {
        $origin = PublicSiteSeo::origin();

        return $origin !== null
            && config('app.url') === $origin
            && str_starts_with($origin, 'https://')
            && $request->isSecure()
            && $request->getSchemeAndHttpHost() === $origin
            && filter_var($request->server->get('REMOTE_ADDR'), FILTER_VALIDATE_IP) !== false;
    }
}
