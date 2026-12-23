# M3 · Page Builder controls and authored-page lifecycle

## What I did

- `Modules/Publishing/resources/js/Components/pages/pages-screen.tsx`: replaced five native selects with the existing v11 Combobox (first section, document, catalogue offer, pattern, image position). Preserved canonical values, callbacks and disabled retired offers. Corrected the stored web-address helper and supplied explicit localized names for authored copy inputs.
- Module CSS and the light theme now style the shared choice-field labels consistently without hardcoded additions to the palette.

## Checks

- Exact source `832d1c2540744d6735b8ffeb28d2e4d526d6acd4`: [hosted CI 51371151309](https://github.com/elcomware/workspace/actions/runs/51371151309) completed with conclusion `success`. Whole-repository hosted checks run in the existing workflow.
- Local `npm run types:check` and `npm run build:ssr` exit 0 after generating Wayfinder; `npm run check`: 1002 files correctly formatted, no warnings or lint errors in 471 files. Token audit: `TOTAL {} dry run`.
- Focused existing Publishing Pest: `{"tool":"pest","result":"passed","tests":10,"passed":10,"assertions":280,"duration_ms":2816}`. Initial isolated CLI fixture lacked its encryption key; rerun with a fresh test key succeeded.
- Fresh disposable PostgreSQL 17.12, PHP 8.4.29 and real production SSR Chromium: normal EN desktop and FR dark phone author workflow. All five shared choices exercised; temporary sections removed before saving. First section Landing and Text, document/custom link, published offer/regular link, Grid pattern and Before text image position selected, with expected displayed values.
- Initial red browser diagnostic showed the French textarea's accessible name included its existing SSR text. Explicit local label fixed it. Final browser exit 0: 20 ordinary anonymous views (EN light and FR actual dark at 1180/390); exactly six intended domain POSTs, zero unexpected writes or JS errors. Draft and unpublished return 404, first and revised publications return 200, private draft preserves prior public copy, final republish updates localized copy/metadata, unpublish cancel keeps Published before confirmation. Canonical links, reciprocal alternates, initial SSR description, exact sitemap inclusion/removal and no horizontal overflow checked at each relevant stage.

## Screenshots

Actual synthetic staff section style choices (EN 1180), revised FR dark 390 draft, and anonymous FR dark 1180 republished view visually inspected. Seven staff workflow screenshots and 20 public views captured in disposable QA. No real public site was changed.

## Self-review against the guide

Shared Combobox and existing tokens used, including its native dialog portal; labels are explicit and localized. No unrelated navigation, heavy copy, workflow or dependency changes. Page Builder inspector layout on narrower screens remains its existing responsive layout.

## Data

No migrations or seed changes. Fresh dedicated loopback database and temporary storage, array mail and synchronous queue, no external providers. Own synthetic page lifecycle only; no owner or production database used. Database rows were not separately audited after the browser runner cleaned up its fixture.

## Speed

No added SQL query, index, cache, network write or queue. Shared controls operate on the draft's existing choices. No broader performance claim.

## Questions and gaps

This closes the ordinary authored-page lifecycle and five-control acceptance slice, not every future CMS page or the full M3/M6 production gate. Production-like final host acceptance and the remaining measured performance and document rendering work are separate.
