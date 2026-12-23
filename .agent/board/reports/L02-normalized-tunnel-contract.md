# L02 · Private normalized tunnel application contract

## Scope

Explicit qualified tunnel transport mode, canonical HTTPS and authoritative visitor address checks, no application proxy trust, continued forwarding-header removal and fail-closed unknown or unqualified configuration. The production preflight checks configuration only and explicitly does not attest the host.

## Verification

- Isolated ordinary normalized transport test red before implementation, then passing with the related configuration preflight tests (4 tests / 59 assertions). Scoped PHPStan 0 errors and Pint passed.
- Hosted source CI [51402695365](https://github.com/elcomware/workspace/actions/runs/51402695365) successful at `90336d5631cca7e0e9f2f638e710f570b7da3642`.

## Remaining

The actual connector/private origin boundary, host-level authoritative visitor mapping, approved ordinary staff/client/public application workflows and visitor-separated rate policy must be qualified in isolated staging with the hosting operator. No external target probing or live ingress/Access/DNS change. The application contract alone is not a launch certificate.
