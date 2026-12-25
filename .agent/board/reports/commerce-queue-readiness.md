# Commerce · Optional transactional checkout worker

## What I did

Added separately opt-in commerce worker to staging and production Compose profiles using the exact transaction-bound PostgreSQL checkout connection and queue from the buyer checkout implementation. Existing Redis workers and independent scheduler remain unchanged. One attempt, 90-second timeout below fixed 120-second retry-after; 120-second stop grace, 384 MiB and 0.20 CPU cap, no internet-facing ports, same restricted runtime/image/env/private networks. Quiet existing aggregate failed-jobs count healthcheck checks only basic DB reachability. Added optional native staging service and an operator readiness checklist covering capacity and disabled feature gates, sandbox vs future live, unsupported purchase modes, scheduler/retention, backup and recovery. No change to source queue connection, runtime guards or ordinary startup.

## Checks

- Test first: 3 deployment contract tests failed because optional worker profiles and native unit were absent.
- Final targeted deployment contracts: 8 tests, 155 assertions; PHP Pint passed.
- Independent Python PyYAML parse of both Compose files confirms merge anchors and absent commerce/scheduler from default service set. Symfony YAML contract tests pin exact worker command, resource ceilings, no ports, hardened shared runtime and native unit.
- Docker CLI unavailable; actual Docker Compose configuration/runtime and ARM capacity not tried. Native `systemd-analyze verify` parsed supplied unit but reports absent host-provisioned `/usr/local/libexec/workspace-check-runtime` and `/usr/bin/php` on this execution host. Native service startup not tried. Actual approved hosting validation remains required.
- Hosted exact whole repository gate pending.

## Screenshots

No UI change.

## Self-review against guide

No new payment workflow or activation. A worker without reviewed source or configuration is not a payment-ready system. Explicit opt-in profile, process limits and native supervision; documentation names only, no credentials. No duplicate scheduler or blind payment replay. No modification of the local development or review overlay.

## Data

No schema or owner data changed. Existing durable checkout/one-use generation and retention remain authoritative. Worker requires exact reviewed buyer checkout source connection; integrate both before enabling.

## Speed

Separate queue to avoid blocking existing Redis mail/default workloads. Resource limits are candidate caps rather than measured capacity; suspend staging on constrained host until measured headroom supports concurrent workloads.

## Questions and gaps

Exact integrated checkout/capture/fulfillment/worker staging run, retention and backup restore, verified merchant sandbox, actual approved seller policy/offer and release rights, operational health and capacity all remain release gates. No live provider, environment value, deployment, scheduler activation or queue worker startup here.
