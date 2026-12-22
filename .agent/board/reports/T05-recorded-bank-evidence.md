# T05 · Inspect recorded bank evidence

## What I did

An authorized Finance reader can now open the saved comparison from the recorded reconciliation list. The tenant-scoped GET reads only the frozen snapshot and presents the stored statement/ledger balances and gaps plus match counts. The capture date is explicit; the UI does not recalculate historical values. A separate bounded history endpoint provides 20 records per page with Older/Latest controls; the existing history route stays compatible.

## Checks

RED initially returned 404 for the missing evidence route. Actual PostgreSQL focused test passed 45 assertions; full BankStatementComparison suite passed 5 tests / 121 assertions (one existing skip): correct stored four-decimal values, ordinary-member and incorrect bank/overflow denial, no actor/fingerprint/account ID projection, and byte-identical detail after a later synthetic entry. The read did not change journal, transaction, match or audit counts. Scoped PHPStan and Pint, TypeScript and client/SSR/frontend checks passed. Independent scope and exact main diff review passed.

## Screenshots

Actual disposable PostgreSQL Chromium generated one synthetic reconciliation using the existing approved workflow, opened the resulting recorded detail in EN1440 then FR390, and verified older/latest navigation through 25 synthetic records in both languages, with no document overflow or browser errors. The French actual evidence view shows the capture time and recorded/not recalculated note. No real financial data was used.

## Self-review against the guide

Reused the existing history list and compact facts layout, only one selected detail at a time. No additional confirmation, posting, matching or calculation workflow created.

## Data

Read-only strict org/entity/bank/record scope with Finance middleware; allowlisted stored decimal strings and integer counts, private/no-store. Raw evidence JSON, fingerprint, actor and ledger account ID never enter the client. Existing confirmation actions and financial records unchanged.

## Speed

One scoped record lookup and bounded JSON projection on deliberate open; list query selects metadata only, 20 rows plus sentinel, with a new scoped ordering index. No current-ledger query, provider call or background work.

## Questions and gaps

The original history GET remains compatible; the UI uses the new cursor endpoint. Corrupt or unsupported historical evidence returns an unavailable response, never made-up balances. Hosted checks required.
