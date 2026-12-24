## What I did

Retired version numbers from the live shared frontend folder names without changing the design:

- `resources/js/components/v11/` → `resources/js/components/design-system/` (41 files).
- `resources/css/v11/` → `resources/css/design-system/` (23 shared style files).
- Public site styles → `resources/css/site/` (17 files).
- Updated every active import, style entry cascade, path-based test and current agent guide/task reference. Historical reports and the distinct read-only `docs/prototype-v11/` source assets were intentionally preserved. Existing CSS selectors were not renamed, and there was no CSS or JSX behavior change.
- Extended the frontend import convention test to require the stable directories.

## Checks

- Red test before moving directories: `Failed asserting that false is true.`. Final focused path, module-isolation and translation checks: `{"tool":"pest","result":"passed","tests":7,"passed":7,"assertions":102,"duration_ms":2062}`.
- Full client/SSR production builds and TypeScript completed. Before/after comparison: all 378 client JS/CSS output files were byte-identical. The client manifest was identical after normalizing only the documented source paths. SSR chunk names/hashes changed because the source module paths moved; do not claim SSR byte equality.
- Actual before/after PHP and Node SSR on the same disposable SQLite database and private loopback: EN/FR home, contact, work and resources all returned HTTP 200 and their initial server-rendered main HTML matched byte for byte (eight pairs). The first harness attempt encountered a lingering test PHP server; rerunning with separately controlled processes passed all eight pairs.
- Whole frontend check: `pass: All 1062 files are correctly formatted (905ms, 9 threads)`; `pass: Found no warnings or lint errors in 477 files (596ms, 9 threads)`.
- Pint for changed PHP test: passed; xmod: `0 refs`; diff check clean.
- Active path inventory returned only the deliberate test assertions that the previous directories are absent. Production reviewed-media source paths in the archived prototype remained unchanged.
- Whole-repository hosted CI pending for this PR.

## Screenshots

No visual change: exact compiled client JS/CSS equality, plus the eight real pre-hydration SSR main comparisons. No new screenshots claimed.

## Self-review against the guide

Both existing entry stylesheets keep their original cascade order. Runtime design classes, component behavior, public route semantics, middleware, lockfiles and workflows are unchanged. Current guides now name the stable design system. Historical records remain accurate for their revisions.

## Data

No database, migration or seed changes; only a disposable synthetic SQLite database was used for the SSR comparison.

## Speed

No bundle-size or performance improvement claim. Client output is byte-identical and SSR renders matched.

## Questions and gaps

The next separate R2 phase refactors translation ownership and transport without changing the public URL's selected language. No production or Docker deployment or public content changes.
