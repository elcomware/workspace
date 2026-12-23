# Workspace mobile and desktop architecture roadmap

## What I did

Reviewed existing central Laravel/Inertia, authorization and portal behavior. Documented an online-first staff/client installable web experience, later native client/API and desktop pilot when justified, and optional tightly bounded local SQLite synchronization with explicit conflict and revocation controls. The database and authoritative application remain centrally administered.

## Checks

- Roadmap formatted and checked against existing route, authentication, portal and calendar architecture. Official reference links included.
- Exact plan source `448255e6190a0beb7d675bdd96edb7e8917eb339`: [hosted CI 51324799241](https://github.com/elcomware/workspace/actions/runs/51324799241), all steps successful.
- Owner confirmed requiring central data protection, with individual offline storage considered high risk.

## Screenshots

None: planning only.

## Self-review against the guide

Do not cache private authenticated records or reuse a client portal grant as staff access. Any offline cache is opt-in, minimized, encrypted and separately gated. No per-device Laravel server or production data replication.

## Data

No migration, native app, API deployment, provider or store action.

## Speed

Mobile transfer budgets are tracked in the release ledger; no new native performance claim.

## Questions and gaps

Actual device install matrix, versioned API, device authentication, secure storage, synchronization conflict/revocation and platform signing need separate implementation and review. Prioritize current production-like staging and web app acceptance first.
