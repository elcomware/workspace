<?php

namespace Modules\Integrations\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Remove credential-bearing callback parameters before outer session middleware remembers the URL. */
final class ScrubPersonalCalendarCallback
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } finally {
            $request->query->replace([]);
            $request->server->set('QUERY_STRING', '');
            $request->server->set('REQUEST_URI', $request->getPathInfo());
        }
    }
}
