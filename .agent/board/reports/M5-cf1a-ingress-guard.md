# M5 · CF1a fail-closed direct ingress boundary

## What I did

Declare the only currently activated ingress mode as direct. Replace the framework's implicit platform/wildcard proxy trust with explicit no-forwarded-trust handling, stripping client-provided Forwarded, X-Forwarded and CF identity/IP headers. Preserve canonical server transport values. Preflight and staging effective-config checks reject unqualified Tunnel, unknown modes, and ambient proxy configuration. No Tunnel activation.

## Checks

- Isolated baseline: 5 tests, 20 assertions, 3 expected failures. Simulated Forge metadata changed the actual request IP/scheme; forged CF identity reached the route and unqualified Tunnel incorrectly returned 200. This proves a local framework behavior, not an observed production exploit.
- Independent and integrated focused green: 10 tests, 171 assertions; Pint and scoped production PHPStan pass.
- Exact source `3207c4a458ca489d4f83de2a69ab16c054a245e6`: [hosted CI 51320500805](https://github.com/elcomware/workspace/actions/runs/51320500805), all steps successful including fresh PostgreSQL.
- Actual disposable loopback TLS nginx/FPM/PostgreSQL/Redis: forged Forwarded/X-Forwarded/CF headers on unauthenticated protected route preserved canonical HTTPS login redirect (302), login GET 200 with no injected host/token, actual 20 distinct synthetic cookie/CSRF logins and protected Delivery smoke (warmup + 2/2 measured). A test harness overlay allowlist initially omitted the two changed bootstrap/config files; it was extended with those exact paths, then the smoke passed.

## Screenshots

None: security boundary and actual HTTP checks.

## Self-review against the guide

No wildcard trust, no header-based activation, no real API/provider interaction or DNS changes. Unsupported modes return 503 before route; static preflight is not actual host certification. Normal direct behavior uses trusted web-server transport fields.

## Data

No schema/data changes; synthetic lab only.

## Speed

No measured performance regression claim; focused smoke passed. No extra network or database work added for the ingress decision.

## Questions and gaps

CF1b requires independently authenticated isolated connector transport and separately verified Access JWT and client-IP handling; two actual independent network identities and rate-limit isolation, origin TLS and bypass rejection. Do not activate a Tunnel using an environment flag alone. Real host, Access, DNS and production remain unconfigured.
