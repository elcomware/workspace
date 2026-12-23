# M2 · Guard unsaved CMS drafts

## What I did

Preserve dirty drafts while the user deliberately switches pages or leaves the editor; confirm abandonment, distinguish the exact authorized save/publish/unpublish request, and safely restore parked history state only after current account, organization, permission and page checks. Provide a volatile single-tab fallback if sessionStorage is unavailable.

## Checks

- Hosted PR #257 source head 838ec9e4fc8491e4dd7b2da02938419d2c4bb09e, [run 51303316914](https://github.com/elcomware/workspace/actions/runs/51303316914): success. Pest 24 skipped, 737 passed (16397 assertions); PHPStan [OK] No errors; Pint PASS 1707 files; VP 925 formatted, 454 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. SSR/Typescript/fresh PostgreSQL passed.
- Local node test for guard exact route/mutation and identity scope, included in 12 passed, no failures.
- Actual isolated browser EN 1440 and FR 390 with injected sessionStorage denial: dirty New page and app departure cancel/proceed, real Back/Forward restore within tab after fresh authority, native beforeunload cancel, one synthetic draft save 302 and fresh reopen; no unexpected requests or overflow.

## Screenshots

Actual EN desktop and FR mobile editor validation. Full mixed theme/width/state acceptance remains part of integrated release.

## Self-review against the guide

Do not silently overwrite saved content or persist another actor's draft. Confirm only when leaving dirty data, retain existing authorization, do not bypass confirmation for unrelated requests. No heavy prose added.

## Data

No migrations or real website publication. One deliberate synthetic private draft save, isolated database. No provider calls.

## Speed

One bounded fallback draft per live tab; no background persistence or additional bulk reads. Fresh scope acceptance is deliberate, not speculative caching.

## Questions and gaps

Final report-only hosted check. Complete role-history edge and staging acceptance remain open; no production readiness claim.
