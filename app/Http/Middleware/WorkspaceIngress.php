<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The direct ingress server supplies the request's authoritative transport fields.
 * Future tunnel ingress must be separately qualified; no header can activate it.
 */
final class WorkspaceIngress
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('workspace.ingress_topology') !== 'direct') {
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

        return $next($request);
    }
}
