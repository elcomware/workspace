# M5 · Offline Access application assertion verification

## What I did

Add a narrow pure verification candidate for signed RS256 application assertions using explicit pinned issuer, single audience, bounded RSA public keys and exact signed type `app`. Strict canonical segments, bounded JSON and duplicate-member rejection (including escaped-equivalent names), key selection, signature, integral time claims and lifetime checks fail closed. Return only a boolean; no identity, session, IP, network or header trust. No middleware activation.

## Checks

- Independent review found missing application type in v1; v2 red 5 tests with four passing and invalid type accepted, corrected 5 tests/217 assertions, including missing, org, invalid and escaped duplicate type. Independent reviewer approved offline-only v2. Integrated same 5/217, scoped PHPStan and Pint pass.
- Exact source file SHA-256 `44e3c8e2175666c48693643a8840031f4fbe2656fc1e3e20897f7cda0188ba33`, test `66d9a280c0d362786529a3f81b81bf4d34d55e5d3e2387f1b9d7aa5ca6b70f21`.
- Exact source `192111816c15df5b632194ccb317b35a51a8d2bc`: [hosted CI 51326062901](https://github.com/elcomware/workspace/actions/runs/51326062901), every step successful.

## Screenshots

None. Offline synthetic cryptographic verification only.

## Self-review against the guide

No bespoke signing in production code, arbitrary key URLs, dynamic network requests, credentials, issuer-derived identity or application login. The existing direct-only fail-closed ingress guard remains active. This is not a production-certified JWT library or live authentication claim.

## Data

Synthetic keys/claims only; no data, provider or DNS changes.

## Speed

Bounded size and key count, no hot-path activation or performance claim.

## Questions and gaps

Real Access must be configured and verified for RS256, actual issuer, singleton application audience/type, time/lifetime and key format. The provider certificate endpoint returns certificates rather than the accepted public-key PEM; trusted provisioning, rotation (documented overlapping keys), expiry/failure and actual provider assertion compatibility must be reviewed. Independently authenticate and isolate the connector and verify actual client IP with distinct real identities/rate-limit behavior. Preserve independent Laravel auth and tenant authorization. Do not enable Tunnel solely through an environment value.

References: [Access application token](https://developers.cloudflare.com/cloudflare-one/access-controls/applications/http-apps/authorization-cookie/application-token/), [validating tokens](https://developers.cloudflare.com/cloudflare-one/access-controls/applications/http-apps/authorization-cookie/validating-json/).
