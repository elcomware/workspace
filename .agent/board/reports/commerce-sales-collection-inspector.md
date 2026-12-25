# Sales order collection and access holds

## Scope

The selected accepted order now has separate attached Terms and Collection & access holds tabs. Commercial acceptance is unchanged. The second tab reads only current scoped neutral Finance authority: exact verified collection amount, remaining amount, billing state and known active case hold count. A missing or mismatched result stays unavailable, never zero, paid or delivered by inference. No raw invoice IDs, source evidence, buyer proof, provider secrets or receipt details are returned in this projection; no payment, refund or delivery controls are introduced. Page rows retain commercial metadata only. Selection is added to the existing bounded eager-load set, avoiding repeated selected-record queries.

## Verification

- Test-first missing-projection failure observed. Synthetic PostgreSQL: nine passing tests, 160 assertions including actual linked collectible, unavailable pending receipt, verified settled with independent active hold, and foreign scope mismatch. SQLite: seven passing tests, 92 assertions, two PostgreSQL-only skips.
- Scoped PHPStan zero errors; TypeScript, actual client build, frontend formatting/lint and canonical EN/FR catalogue generation passed.
- Actual isolated Chromium, EN desktop 1440×900 light / FR phone 390×844 dark: both verified settled with a live hold and unavailable billing with known zero holds. No horizontal or attached-tab overflow, no page errors. Shortened French tab caption after visual inspection.
- Four screenshots contain synthetic fixture data only. Full hosted gates remain required.

## Operational limits

Only the Sales staff order register is changed. Its existing sales-management permission remains in force. Collection and hold information does not independently authorize fulfilment, refunds or financial postings. No production deployment, live provider call or owner data mutation.
