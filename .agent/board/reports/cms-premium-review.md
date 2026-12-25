## What I did

Implemented the approved Website CMS register and content editor layouts in the existing application, not raster assets. Removed the single redundant register tab and duplicate visible heading. The compact register owns content-type and locale dropdowns, bilingual search, actual publication counts, list/gallery, bounded client pagination and a selected-record inspector using real cover/media and live copy. Type and locale options remain the currently supported CMS types and authored EN/FR data; no invented content-type or locale CRUD.

- `Modules/Publishing/resources/js/Components/cms/cms-register.tsx`, `cms-screen.tsx`, `Modules/Publishing/resources/css/cms-premium.css`: register, selected preview, publication states, permissions and compact responsive layout.
- `resources/js/components/design-system/CMS.tsx`, `CmsContentInspector.tsx`: existing editor, compact connected shared TabList, actual content fields and design asset sidebar, one save/publish action pair in the header, independent preview locale. Draft recovery, validation, publication and permissions remain. Homepage/story preview shows the actual published public page, not a simulated draft.
- `CmsLocalePicker.tsx`, `cms-locale-picker.css`, `cms-locales.ts`: reusable generic locale dropdown with opt-in editing label, actual language count, and a meter/percentage based on fully completed supported locales. Preview remains plain and independent. Actual CMS copy completion and per-locale status derive from real required fields; unknown/inconsistent progress is omitted. Authored and preview language initialize from actual workspace locale.
- `lang/catalogues/{en,fr}/cms-workbench.json`: bilingual labels and regenerated root catalogues.
- `scripts/agent/cms-workbench.test.mjs`: regression tests for locale completion, publication state, pagination and attached tabs.

## Checks

| Check                        | Command                                                                                                      | Real final output line                                                                                        |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- |
| Targeted tests               | `node --experimental-strip-types --test scripts/agent/cms-workbench.test.mjs`                                | 5 tests, 5 pass, 0 fail                                                                                       |
| Frontend build               | `npm run build:ssr`                                                                                          | Client and SSR completed; final SSR `✓ built in 4.34s`; exit 0                                                |
| TypeScript                   | `npm run types:check`                                                                                        | `tsc --noEmit`; exit 0, no diagnostic                                                                         |
| Whole frontend               | `npm run check`                                                                                              | `pass: All 1206 files are correctly formatted`; `pass: Found no warnings or lint errors in 501 files`; exit 0 |
| Modules                      | `php scripts/agent/xmod.php`                                                                                 | `0 refs`                                                                                                      |
| Tokens                       | `python3 scripts/agent/tokenize.py`                                                                          | `TOTAL {} dry run`                                                                                            |
| Locale catalogues            | `php scripts/agent/build-translation-catalogues.php --check`                                                 | `en: 5548 translation keys`; `fr: 5548 translation keys`; `Translation catalogues are consistent.`            |
| Media                        | `php artisan media:doctor` (isolated scratch)                                                                | `Media storage is healthy.`                                                                                   |
| Fresh install                | `php artisan migrate --seed --force` (new CPU-local SQLite only)                                             | exit 0; synthetic seed completed                                                                              |
| Migration recheck            | `php artisan migrate --force` (same scratch SQLite)                                                          | `INFO Nothing to migrate.`                                                                                    |
| Pest/PHPStan/Pint            | Not available in copied runtime-only vendor; PHP 8.6 local runner with dev constraints. No PHP code changed. | Exact repository CI required; not claimed                                                                     |
| PostgreSQL fresh/index audit | Not attempted locally, SQLite-only isolated browser environment                                              | Exact hosted CI required; not claimed                                                                         |

## Screenshots

Actual browser captures in `/tmp/cms-review-proof/`, browser log `/tmp/cms-browser-final.log`; gallery `/tmp/cms-review-proof/index.html`. English/light 1586 desktop and 390 phone; French/dark 1586 desktop and 390 phone; gallery, Design tab, independent French article preview. The compact tab strip measures 39.19 px. Follow-up language standard browser proof at /tmp/cms-language-proof/ (log /tmp/cms-language-browser.log) verifies editing-language label, 2 languages, actual 0% → 50% → 100% on an unsaved synthetic article with real English/French required fields; 100% does not imply publication. Independent preview picker stays plain. French UI defaults to French authored content. All 10 updated captures have no overflow, page errors or overlapping language summary. Actual register name 16 px semibold, thumbnails 76.8 × 51.2 px on desktop, 57.6 × 38.4 px on phone. No viewport overflow or browser page errors in the successful matrix. Actual French synthetic draft saved and persisted after reload; original summary restored and published in isolated scratch only. Created one new synthetic draft after all screenshots: verified actual 13 records paginate as 12 + 1, then Previous returns 12. Final localization correction: range footer uses actual visible rows within current filters. Browser proof EN 1–12 of 13, 13–13 of 13 and 0–0 of 0; FR 1–12 sur 13, 13–13 sur 13 and 0–0 sur 0. Gallery page two and 390 px FR page two verified. Eight final range captures, no overflow or page errors, in /tmp/cms-range-proof/ and /tmp/cms-range-browser.log. The register preview uses real media cover plus actual authored copy, not the illustrative generated screenshot or a fabricated image of the live page. Article content remains actual stored text; no headings invented to match visual markup.

## Self-review against the guide

Used shared controls, official shell, actual palettes, compact connected TabList, local module-scoped CSS, existing formatting and translation dictionaries. Visual inspection caught and corrected a Portal CSS name collision (published green rather than gold) and a legacy sticky savebar that overlaid the editor. The existing legacy homepage/story preview is a live published iframe; it is now labelled live instead of implying an unpublished draft. Register pagination works over the already-projected content records; no new backend pagination was invented for this small register.

## Data

No migrations, schema, seeders or production/user data changed. A newly created SQLite test DB with synthetic seed data was used; edits and publication stayed there. Neither owner development database nor production was accessed. No changes to workflow or lock files.

## Speed

No query/caching/API changes; all existing CMS bounded-revision read budgets retained. No new eager loads, network calls, queues, indexes or storage paths. The selected preview displays the already-loaded real cover and visible copy; browser lazy-loads list thumbnails.

## Questions and gaps

This is a local candidate only; owner visual review, integrated frontend checks, hosted PostgreSQL and ARM release gates remain the root agent's responsibility. Existing CMS backend supports EN/FR; generic selector is extensible, but does not pretend arbitrary extra authored locales actually exist. No new server-side pagination/query change, backend functionality, or generated design asset. Existing offer-editor parallel work must be merged carefully around the shared Editor; generated catalogues rebuilt from union of canonical source domains.
