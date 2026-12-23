<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;

/** Keep identity-bearing application pages out of the production renderer. */
final class PublicSiteSsrGateway extends HttpGateway
{
    /** @param array<string, mixed> $page */
    public function dispatch(array $page, ?Request $request = null): ?Response
    {
        $request ??= request();

        if (app()->isProduction()
            && (! $request->routeIs('home', 'site.home', 'site.page')
                || ! $request->isMethod('GET')
                || $request->user() !== null
                || $request->has('layout-preview'))) {
            return null;
        }

        return parent::dispatch($page, $request);
    }
}
