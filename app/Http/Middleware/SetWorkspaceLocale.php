<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

final class SetWorkspaceLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = App::currentLocale();
        $language = strtolower(explode('-', str_replace('_', '-', $request->user()?->locale ?? 'en'), 2)[0]);
        App::setLocale(in_array($language, config('app.available_locales', []), true) ? $language : 'en');

        try {
            return $next($request);
        } finally {
            App::setLocale($previous);
        }
    }
}
