<?php

namespace App\Http\Middleware;

use App\Support\WorkspaceIngressPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The trusted origin supplies authoritative transport fields. Tunnel mode
 * requires an independently qualified normalized FastCGI boundary.
 */
final class WorkspaceIngress
{
    public function handle(Request $request, Closure $next): Response
    {
        $topology = config('workspace.ingress_topology');
        if (! WorkspaceIngressPolicy::configured($topology)) {
            return response('', 503);
        }

        // Replace Laravel's default proxy middleware, including its automatic
        // platform detection and wildcard config fallback. The trusted web
        // server supplies REMOTE_ADDR, HTTPS, SERVER_PORT and HTTP_HOST itself.
        $request::setTrustedProxies([], 0);

        foreach ($request->headers->keys() as $name) {
            if ($name === 'forwarded' || $name === 'true-client-ip' || $name === 'x-real-ip'
                || str_starts_with($name, 'x-forwarded-') || str_starts_with($name, 'cf-')) {
                $request->headers->remove($name);
                $request->server->remove('HTTP_'.strtoupper(str_replace('-', '_', $name)));
            }
        }

        if ($topology === 'tunnel' && ! WorkspaceIngressPolicy::acceptsNormalizedTransport($request)) {
            return response('', 503);
        }

        return $next($request);
    }
}
