# T11 · Client file review first-paint consistency

## What I did

Make the file-review URL guard deterministic in both server and browser renders. Root-relative paths and explicit HTTP(S) URLs are accepted after parsing with an inert origin; protocol-relative, credential-bearing, unsafe scheme, backslash and control-character URLs are rejected. No browser globals are accessed during render. No change to file authorization, storage or download routing.

## Checks

- Exact source `d19f8fc276aec2ea1a8c3a8f1bc55bdeb4d5209e`: [hosted CI 51310039989](https://github.com/elcomware/workspace/actions/runs/51310039989), job and all steps success, including locked installs, SSR build, VP, TypeScript, whole PHPStan/Pint/Pest, module references, tokens, and fresh PostgreSQL.
- Focused Node regression: 2 tests passed, no failure; scoped VP clean. Initial lint rejected a control-character regex; equivalent explicit character-code validation passes without suppression.
- Actual runtime regression: direct portal Files initially reported React hydration error #418; fixed baseline and subsequent scoped stylesheet candidate passed 28/28 direct route/locale/JS/no-JS cases, including client home/project/files/messages/invoices/support.

## Screenshots

Disposable browser evidence captured for EN desktop and FR mobile portal routes, including initial paint with JavaScript disabled. Full release-width and role matrix remains separate.

## Self-review against the guide

No visual design or user-facing strings changed. Preserved the server/client URL decision and existing file access checks.

## Data

No migration, seed, production data, or provider calls.

## Speed

No new queries or assets. A deterministic URL parse replaces browser-only origin access.

## Questions and gaps

This corrects the hydration defect, not the full client-portal or staging acceptance. The separate M4 route-owner CSS slice verifies first-paint styling.
