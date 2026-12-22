## What I did

- Existing bilingual Contact form now sends bounded campaign attribution, with only a known same-site source or an outside HTTP(S) origin, capped acquisition labels, and the opaque public campaign code. It sends no full referrer, IP, tracking cookie or browser history. The existing offer prefill still uses the same form.
- Unchanged retries retain the same submission UUID. The form keeps the visitor's inputs on a 409 and offers an explicit new-brief choice; it does not silently create a second enquiry.
- Marketing's existing row menu now opens the public link dialog only for authorised managers on the configured public tenant and only while a ready campaign is in its scheduled window. The dialog prepares either language, copies only the generated public URL, and provides a selected-text fallback if the clipboard is unavailable. The server checks eligibility again on POST.

- The Sales intake uses a scoped immutable submission UUID and fingerprint, with a unique database claim, neutral replay, and no browser-supplied numeric campaign. Marketing issues an opaque code only for the configured public tenant, an authorized manager and a ready in-window campaign. Structured contact metadata, verified Catalogue offer IDs and bounded source attribution are stored on the original enquiry, not a duplicate form table.

## Checks

| Check                 | Command                                                                                | Real final output line                                                                                                                                                                                                                                                                                                                                                                                                                           |
| --------------------- | -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Focused client checks | `vp check` on the six affected client files                                            | `pass: Found no warnings or lint errors in 5 files`                                                                                                                                                                                                                                                                                                                                                                                              |
| TypeScript            | `tsc --noEmit`                                                                         | No output, exit 0 on final sources                                                                                                                                                                                                                                                                                                                                                                                                               |
| PHP formatting        | `php vendor/bin/pint --test Modules/Marketing/app/Services/MarketingDashboardData.php` | `{"tool":"pint","result":"passed"}`                                                                                                                                                                                                                                                                                                                                                                                                              |
| CSS token check       | `python3 scripts/agent/tokenize.py Modules/Marketing/resources/css/marketing.css`      | `TOTAL {} dry run`                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Diff                  | `git diff --check`                                                                     | No output, exit 0                                                                                                                                                                                                                                                                                                                                                                                                                                |
| Attribution helper    | Node assertions directly against TypeScript                                            | `PASS 6 pure attribution cases: bounded UUID/labels, origin-only, known source, ignored numeric/private/IP/credentials`                                                                                                                                                                                                                                                                                                                          |
| Fresh install         | `php artisan migrate --seed --no-interaction` in isolated PostgreSQL                   | Exit 0, browser then authenticated and performed the workflow                                                                                                                                                                                                                                                                                                                                                                                    |
| Actual Chromium       | Isolated seeded public attribution workflow                                            | `PASS browser: staff French ready campaign builds/copies opaque link; anonymous French brief retains bounded attribution; lost response retried with same UUID exactly once; real conflict recoverable without losing inputs; numeric campaign ignored and route source captured; staff converted to exactly one opportunity; English and French share the same campaign UUID; centered at 390px, keyboard language switch, and no page errors.` |

- Backend typed test: isolated PostgreSQL 17 and SQLite each passed 2 tests / 63 assertions; broader SQLite Sales, Marketing and public flow passed 9 / 257. Scoped PHPStan and Pint passed. The first broad PostgreSQL run exposed the pre-existing proposal revision aggregate lock, addressed separately in #56. No legal, marketing visit or revenue claim.

Other whole-repository checks belong to the integration branch; this slice does not claim them.

## Screenshots

Gallery: `workspace-resume-evidence/public-attribution-verify/index.html`. Viewed the final centered French staff link dialog at 1440, 1180 and 390 px, plus French public form success and actual conflict at 390 px. This slice did not run a separate dark-mode screenshot set.

## Self-review against the guide

- Kept the project’s existing Contact layout, branded controls, campaign table and permissions. The added dialog uses real buttons, keyboard focus and status/error announcements.
- Existing Marketing and public site content outside the link flow is intentionally unchanged; a few surrounding campaign table and CMS action labels remain untranslated in French. The staff action remains within the existing row menu, not another navigation entry.

## Data

No production or owner database was contacted. Synthetic records were created and converted only inside the disposable local PostgreSQL schema. Mail used Laravel's array transport. Server-side attribution migration and regression suite are documented with the integrated backend work.

## Speed

No new client dependency, tracking request or persistent visitor identifier. One existing request per public submission and one explicit request per staff link generation. Staff row eligibility only uses loaded data, an existing permissions lookup and in-memory checks.

## Questions and gaps

This slice does not implement visit counts, landing-page conversion dashboards, confirmation email, or public hosting. Staff-link generation currently assumes the public contact route shares the app origin.
