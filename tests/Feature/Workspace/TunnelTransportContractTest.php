<?php

use App\Http\Middleware\WorkspaceIngress;
use Illuminate\Http\Request;

it('allows only explicitly configured normalized tunnel transport in an isolated fixture', function () {
    config([
        'workspace.ingress_topology' => 'tunnel',
        'workspace.tunnel_transport' => null,
        'app.url' => 'https://workspace.example.invalid',
        'trustedproxy.proxies' => null,
    ]);
    $request = Request::create('https://workspace.example.invalid/', 'GET', [], [], [], [
        'REMOTE_ADDR' => '192.0.2.44',
    ]);
    $middleware = new WorkspaceIngress;
    $next = static fn () => response('ordinary public fixture');
    expect($middleware->handle($request, $next)->getStatusCode())->toBe(503);

    config(['workspace.tunnel_transport' => 'normalized-fastcgi']);
    expect($middleware->handle($request, $next)->getStatusCode())->toBe(200);
    expect($middleware->handle($request, $next)->getContent())->toBe('ordinary public fixture');

    config(['workspace.ingress_topology' => 'unconfigured']);
    expect($middleware->handle($request, $next)->getStatusCode())->toBe(503);
});
