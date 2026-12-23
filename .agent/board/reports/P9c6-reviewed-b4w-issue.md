# P9c.6 · Review exact B4W evidence before issue

## What I did

Current eligible closed-year preview prepares a consistent fresh assessment, then the manager reviews it and explicitly confirms a reason. Authenticated encrypted token binds organisation, member, selected plan/year, version, prior publication, ten-minute expiry and exact canonical evidence digest. Publication re-captures evidence inside existing positive-witness, plan/epoch and repeatable-read transaction; stale evidence, expiration, competing publication or rule revision reject. The first issued scorecard and corrections remain immutable. No configured-policy issue can use the legacy internal no-token path.

- `PrepareB4wCompanyReview.php`, `B4wCompanyReviewToken.php`, `PublishB4wCompany.php`: scoped read-only repeatable-read prepare, exact rational source/evidence digest, authenticated token comparison inside write transaction. The as-of day is meaningful and retained; no generic list sorting or rounded score matching.
- `B4wCompanyIssueController.php`, scorecard controller and routes: JSON only, bounded inputs, throttled, no-store/no-referrer. No token on GET; no session flash of reason. HTTP has no unreviewed publication path.
- `b4w-company-scorecard.tsx` and locales: compact review button, refreshed complete scorecard, reason and explicit confirmation below detail, cancel or stale error and re-review. Token remains in memory, no URL/history or persisted storage. Network uncertainty directs the manager to verify history before retry.
- Unit and feature tests: exact source map canonicalization, same displayed score but changed exact value, wrong actor, incomplete evidence, expiry, invalid/missing/modified token, HTTP role and no-flash gates, first issue, replay and correction.

## Checks

| Check                                | Command                                                                                                                                                                                                  | Real final output                                                   |
| ------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| Initial red                          | targeted Pest before class/routes                                                                                                                                                                        | missing review service and HTTP 405                                 |
| SQLite                               | `php vendor/bin/pest tests/Feature/B4wFivePointPublicationTest.php tests/Feature/B4wReviewedIssueTest.php tests/Feature/B4wCompanyPublicationTest.php tests/Unit/Strategy/B4wCompanyReviewTokenTest.php` | `"result":"passed","tests":4,"passed":4,"assertions":130`           |
| PostgreSQL 17                        | same against disposable PG                                                                                                                                                                               | `"result":"passed","tests":4,"passed":4,"assertions":130`           |
| Real PostgreSQL concurrency          | `php scripts/verify-b4w-company-publication-concurrency.php`                                                                                                                                             | `"pass":"same_review_token_concurrent_publishers"`; `"completed":8` |
| Frontend                             | `npm run check`                                                                                                                                                                                          | 882 files formatted, 442 linted, no errors                          |
| TypeScript                           | `npm run types:check`                                                                                                                                                                                    | exit 0                                                              |
| SSR                                  | `npm run build:ssr`                                                                                                                                                                                      | exit 0                                                              |
| PHPStan                              | `php vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                                                                                                                                         | `"result":"passed","errors":0`                                      |
| Pint                                 | `php vendor/bin/pint --test`                                                                                                                                                                             | `"result":"passed"`                                                 |
| Module boundary                      | `php scripts/agent/xmod.php`                                                                                                                                                                             | `0 refs`                                                            |
| Full exact hosted CI / release gates | PR                                                                                                                                                                                                       | pending                                                             |

## Screenshots

Actual Chromium, disposable synthetic records. EN desktop first issue 2.50/5, stale review after exact evidence change receives 422, fresh refreshed 3.97/5 correction, prior historical score 2.50 unchanged. FR dark 390 correction review, no horizontal overflow or console errors. Inspected EN and FR actual screenshots. Full viewport matrix remains release gate.

## Self-review against the guide

Existing shared panel/controls, cream and dark, bilingual concise help and score detail, explicit reason. No new CSS. The review digest describes what was reviewed and matches a consistent transaction snapshot, not a claim no new evidence may arrive after that snapshot began.

## Data

No new migration or seeder. Disposable SQLite/PostgreSQL only. Two concurrent workers on the identical reviewed token result in exactly one publication, one stale rejection. No real data or external publication delivery. No reason or token in generic audit metadata.

## Speed

Prepare adds bounded snapshot read only on explicit action; GET never prepares token. No new index, cache or queue. Existing capture and publication bound unchanged; full page budgets remain release gate.

## Questions and gaps

Initial annual measurement-rules editor and other production/staging gates remain. No real user financial/HR decision automated. The review is internal; this does not send a publication outside Workspace.
