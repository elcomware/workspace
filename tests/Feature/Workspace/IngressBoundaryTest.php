<?php

namespace Tests\Feature\Workspace;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class IngressBoundaryTest extends TestCase
{
    public function test_direct_requests_ignore_forged_proxy_and_cloudflare_headers_even_with_wildcard_framework_configuration(): void
    {
        config(['workspace.ingress_topology' => 'direct']);
        Route::get('/_ingress-probe', fn (Request $request) => response()->json([
            'ip' => $request->ip(),
            'origin' => $request->getSchemeAndHttpHost(),
            'forwarded' => $request->headers->has('Forwarded'),
            'cfIdentity' => $request->headers->has('CF-Access-Authenticated-User-Email'),
            'cfIp' => $request->headers->has('CF-Connecting-IP'),
            'cfJwt' => $request->headers->has('CF-Access-Jwt-Assertion'),
            'prefix' => $request->headers->has('X-Forwarded-Prefix'),
            'forwardedIp' => $request->headers->has('X-Forwarded-For'),
        ]));

        foreach ([null, '*'] as $proxies) {
            config(['trustedproxy.proxies' => $proxies]);

            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.44', 'HTTPS' => 'on', 'FORGE_SERVER_ID' => 'synthetic'])
                ->getJson('https://workspace.on-forge.com/_ingress-probe', [
                    'Forwarded' => 'for=203.0.113.4;proto=http;host=untrusted.invalid',
                    'X-Forwarded-For' => '203.0.113.4',
                    'X-Forwarded-Proto' => 'http',
                    'X-Forwarded-Host' => 'untrusted.invalid',
                    'CF-Connecting-IP' => '203.0.113.8',
                    'CF-Access-Authenticated-User-Email' => 'untrusted@example.invalid',
                    'CF-Access-Jwt-Assertion' => 'unverified-token',
                    'X-Forwarded-Prefix' => '/untrusted',
                ])->assertOk()->assertExactJson([
                    'ip' => '192.0.2.44',
                    'origin' => 'https://workspace.on-forge.com',
                    'forwarded' => false,
                    'cfIdentity' => false,
                    'cfIp' => false,
                    'cfJwt' => false,
                    'prefix' => false,
                    'forwardedIp' => false,
                ]);
        }
    }

    public function test_unqualified_or_unknown_ingress_topology_never_reaches_an_application_route(): void
    {
        Route::get('/_ingress-probe', fn () => response('should-not-be-reached'));
        foreach (['cloudflare-tunnel', 'cloudflare-strict', 'forwarded', '', null] as $topology) {
            config(['workspace.ingress_topology' => $topology]);
            $this->get('/_ingress-probe', [
                'CF-Connecting-IP' => '203.0.113.8',
                'CF-Access-Jwt-Assertion' => 'synthetic-unverified-token',
            ])->assertStatus(503)->assertDontSee('should-not-be-reached');
        }
        config(['workspace.ingress_topology' => 'direct']);
        $this->get('/_ingress-probe')->assertOk();
    }
}
