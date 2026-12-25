<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

final class SetWorkspaceLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = App::currentLocale();
        $user = $request->user();
        $routeLocale = $request->routeIs('site.home', 'site.page', 'site.brief', 'site.apply') ? $request->route('lang') : null;
        if ($request->routeIs('portal.commerce.guest.*')) {
            $guestLocale = $request->routeIs('portal.commerce.guest.show') ? $request->query('lang', 'en') : $request->session()->get('commerce.guest_locale');
            $routeLocale = in_array($guestLocale, ['en', 'fr'], true) ? $guestLocale : 'en';
        }
        $preferred = is_string($routeLocale) ? $routeLocale : ($user instanceof User ? $user->locale : 'en');
        $language = strtolower(explode('-', str_replace('_', '-', $preferred), 2)[0]);
        App::setLocale(in_array($language, config('app.available_locales', []), true) ? $language : 'en');

        try {
            return $next($request);
        } finally {
            App::setLocale($previous);
        }
    }
}
