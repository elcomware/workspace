# P6b4b — Private recipient desk, result versions and receipt acknowledgement

## What I did

Added a private, bounded recipient desk showing current released results only (cycle and publication date distinguish repeated reviews), historical version links, and explicit receipt acknowledgement for the current exact result by the still-entitled frozen subject only. Receipt means received, not agreement. Current and requested historical audience checks both apply. Acknowledgement is immutable, tenant/subject/version bound, and repeat requests are idempotent. Moved the explanatory text into a help tip and tightened the existing result screen without changing the score.

## Checks

- Red: actual built application returned 404 on the missing recipient route.
- SQLite and PostgreSQL 17: 5 tests, 373 assertions each. Actual 25/26 recipient cursor via real synthetic launches, no query growth, no leaked other recipient, stale correction rejected, frozen subject/lead and current-binding checks, collective lead cannot acknowledge.
- Separate real PG processes (isolated synthetic fixture): two simultaneous acknowledgements returned success, exactly one receipt and audit event. Publisher held its transaction while an old-version acknowledgement raced; version 3 committed, old version refused, zero receipts for corrected target.
- Source PHPStan 0 errors; Pint, TypeScript and actual production build passed.
- Independent draft review completed; hosted CI pending.

## Screenshots

Actual Chromium authenticated synthetic users: EN1440 light and FR390 dark. Open recipient list, open own release, acknowledge, reload and see confirmed receipt; no horizontal overflow, raw answer disclosure, browser errors or HTTP 500. Visually inspected and compacted panel spacing, moved explanatory copy to help tip, and added cycle/date to list. Final screenshots delivered to requester.

## Self-review against guide

No real individual result or employment decision. Separate actor, owner and exact publication; no acknowledgement for manager/lead-only audiences. No private raw submissions, rationale or reviewer identity exposed. Private/no-store headers; cursor rather than unbounded results.

## Data and speed

Additive acknowledgement table, composite tenant+subject publication foreign key, and recipient list indexes. Same query count at one and 26 eligible synthetic results. No per-row authorization query. Acknowledgement and correction locks synchronize via cycle/target.

## Questions and gaps

Future development agreements, aggregated talent matrix UI, global navigation walkthrough and staging validation remain separate.
