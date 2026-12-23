<?php

use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetWorkspaceLocale;
use App\Http\Middleware\ThrottlePasswordRecovery;
use App\Http\Middleware\WorkspaceIngress;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Access\Http\Middleware\PrivateInvitationResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, WorkspaceIngress::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        // Staff invitation responses carry a bearer token in the route, even on redirects.
        $middleware->prependToPriorityList(EncryptCookies::class, PrivateInvitationResponse::class);

        $middleware->web(append: [
            SetWorkspaceLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ThrottlePasswordRecovery::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A missing model or an explicit abort never reaches the route fallback.
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->isMethod('GET') && ! $request->expectsJson() && $request->user()
                && $request->is('work', 'work/*', 'dashboard', 'dashboard/*', 'settings', 'settings/*')) {
                $render = fn () => app(WebsiteController::class)->missing();

                // Route binding can fail before the web stack shares the workspace props.
                return Inertia::getShared('workspace') === null
                    ? app(HandleInertiaRequests::class)->handle($request, $render)
                    : $render();
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

(require __DIR__.'/freshcheck.php')($app);

return $app;
