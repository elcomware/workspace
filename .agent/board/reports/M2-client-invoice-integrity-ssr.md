# M2 — Client invoice integrity and localized SSR previews

## Change

Atomic backend and UI correction. Legacy client invoice display is allowed only when its selected lines, allocation and payment raw decimals are finite, valid, safely bounded, and payment-wide allocation evidence is consistent. Unavailable/frozen-marked rows return only existing scoped reference, dates and currency, with no amounts, lines or receipts. Cross-project allocation aggregate is used solely for validation, not exposed. There is no protected frozen amount publication or accounting mutation. Client invoice preview initially renders authorized accessible text on SSR, then constructs localized canvas sheets after hydration. Any unsafe or unavailable aggregate is not displayed as a partial total. Download is disabled for unavailable/stale sheets.

## Verification

- Actual isolated PostgreSQL/Chromium RED: direct selected invoice returned HTTP 200 but server renderer failed `document is not defined`, leaving blank initial markup. Invalid EUR allocation presented Paid/zero balance without receipt, and frozen marker leaked lines. Separate stale grant concern covered under its own change.
- Actual GREEN combined isolated app: 113 bounded assertions, English and French direct selected invoice SSR/no-JS markup plus hydrated invoice and receipt canvas PDF downloads. Valid synthetic invoice total 110, allocation 30 and balance 80; invalid/frozen rows unavailable and no canvas/PDF, draft and wrong-project data excluded, SSR no errors. Actual screenshots visually inspected, no real customers, payments or external requests.
- Independent backend review required payment-wide aggregate, exact bounded decimal/cents, nonpositive and malformed-storage safeguards. Real PostgreSQL 8/163, SQLite 6/111 + two expected PG-only skips. PG NaN and invalid hidden sibling, SQLite malformed text and over-scale fail closed before casts. Valid split reveals only own share. Independent reviewer approved raw-safe scope.
- Root integrated Node SSR/aggregate/localization tests 5/5, PHPStan zero, Pint, VP, TypeScript/build/SSR, module boundaries zero. Focused SQLite 11/299 (two expected skips), PostgreSQL 14/708 including combined grant and portal actions. Integrated later SQLite 773 passed/24 skips, 17,950 assertions. No financial posting, rate, real data or workflow changes.
- Initial source CI 51339242554 failed only the five new Node test promises. Awaited test registration, same assertions and unchanged product source. Node 5/5 repeated and local repository-scope VP type-aware check zero warnings. Exact corrected source `d4a729b3c9c37468d8f9a0ceb0e4ee9858ca5585`: [hosted CI](https://github.com/elcomware/workspace/actions/runs/51339790927) completed successfully.

## Remaining

This intentionally does not authorize publishing frozen reviewed amounts to clients; that requires a dedicated client-safe disclosure policy and exact document contract. Actual concurrent account transfer and existing mixed historical project content have separate security gates. No claim of statutory invoice approval, production deployment or full UI acceptance.
