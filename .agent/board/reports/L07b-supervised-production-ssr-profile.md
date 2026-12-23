# L07b · Supervised private SSR profile and transport admission

## Scope

A dedicated SSR service shares web's network namespace and runs the fixed loopback supervisor; it receives neither the application secret env file nor media/log mounts, and publishes no host port. Edge admission waits for both healthy web and SSR. The production raw/effective configuration guard requires the explicit normalized tunnel contract. Application caps total 2,016 MiB including the 320 MiB SSR allowance. The separate production database and service budget remain an estimate, not a capacity result.

## Verification

- Parsed candidate YAML and confirmed shared namespace, no SSR env/volume/host-port mapping, edge health dependency and application memory cap total. PHP and shell syntax passed.
- Application dependency #328 (SSR privacy) and #329 (normalized tunnel contract) are merged and green; their isolated verification is recorded separately.
- Hosted source CI [51403429415](https://github.com/elcomware/workspace/actions/runs/51403429415) successful at `56af6997e75cceface99bdf2b0d56950fa15b369`.

## Remaining

Actual Docker/ARM image, private network/socket/connector separation, host startup and controlled staging readiness have not been verified here. Do not deploy, enable TLS/DNS or switch the live site until those and owner approvals pass.
