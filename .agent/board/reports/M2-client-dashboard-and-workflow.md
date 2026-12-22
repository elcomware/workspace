# M2 · Bilingual client dashboard and real project workflow

## Scope

Localize the client home (not just the already localized project views) and remove a redundant project-list footer. Use compact existing card and control patterns: no stretch-to-column filler for a short project list, and a two-by-two delivery stage display on small phones. Fix the aggregate review/support KPI destination when the selected quick-action project has no outstanding records; preserve selected-project actions. Keep authored project, file, team and organisation names unchanged; localize only generated decision suffixes and client feedback messages.

## Verification

- Actual baseline at 390 French: client shell was French but dashboard title, KPIs, filters, buttons and sections still English; French Priorities heading absent. Final English/French dashboard uses shared translation keys, formatted counts/dates and explicit localized help labels.
- Real client Chromium against isolated, seeded PostgreSQL with production frontend+SSR; final 12 EN/FR × 1440/1180/390 × light/dark home combinations, both mobile dashboard views, no horizontal overflow. Select a second actual project with no pending review and verify the aggregate review card opens the project with pending reviews. Project selector and mobile tabs work. After inspection, removed repeated footer navigation and compressed the formerly stretched project list; mobile phases wrap into two readable rows.
- Full actual synthetic client project workflow: matching approver downloads a private shared Media library file (200, exact synthetic bytes), approves one version, requests changes on another, posts a project message, opens a support request and replies. Separate French reviewer sees no approval/change-request controls, submits a comment and receives translated feedback. Another project is 403 and a different grant on the same project cannot see the first client's support ticket; internal content remains hidden. After the browser run, the six actual database outcomes (approval, changes, message, ticket, reply and French reviewer comment) all verified true.
- Early file download returned 404 because the fixture had inserted a bare asset without project-library ownership; corrected the fixture through the existing LibraryIngest service and verified real download. The authorization guard was preserved, not bypassed.
- Regression tests for existing Portal and Support, phase-gate locale suffix with authored name/URL unchanged, dictionary parity. Final SQLite targeted 6 tests/247 assertions, isolated PostgreSQL 3 tests/235 assertions, full local 548 tests (530 passed, 18 expected skips), 10,431 assertions. Pint/PHPStan, frontend formatting/types and production SSR build passed. Exact candidate CI and independent review required.

## Data and limitations

All accounts, projects, files and actions are disposable synthetic fixture data, no real mail or provider delivery; external browser requests blocked. Existing client access/decision authorization, invoice and payment workflows unchanged. The invoice section was visited as an empty state; no actual invoicing action. Stored old feedback bodies are retained. No claim of all T11/T15 acceptance, real client onboarding/hosting, provider mail, or production readiness.
