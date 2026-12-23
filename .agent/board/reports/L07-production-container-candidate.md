# L07 · Separate production application container candidate

## Scope

Production-only Compose project, no published host ports, connector network only for the edge, independent data/restricted-egress networks and dedicated private/public media and operations logs. Separate runtime and migration identities; externally provisioned dedicated PostgreSQL 18 and Redis TLS services. Web/FPM, workers, scheduler, edge and host memory budget are explicit. The runtime and effective-configuration guards retain the existing application preflight and intentionally cannot activate the unqualified tunnel mode. Candidate only.

## Verification

- Parsed YAML with PyYAML 6.0.3 and verified no host ports, edge/data network separation, three independent volumes and 1,696 MiB aggregate application process caps.
- Shell and PHP syntax passed; synthetic absent-marker, staging database target and effective application identity were refused by the candidate guards.
- Hosted source CI [51400355258](https://github.com/elcomware/workspace/actions/runs/51400355258) successful at `9f02d8bb343d5a3245985d33a92b52e3dc2e253e`.

## Remaining

Docker/Podman and actual ARM host were unavailable locally. No Compose startup, hosting, image build or real isolated limits verification is claimed. Finish L02 tunnel boundary and public SSR process/logging, actual ARM archive and staging rehearsal before activating production. No live ports, secrets, DNS or deployment changed.
