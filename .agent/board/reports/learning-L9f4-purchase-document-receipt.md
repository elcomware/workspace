# L9f4 — Accepted purchases and verified receipts in Documents

## Scope

The single client document register now includes accepted purchase records for the current verified buyer, including training purchases. An accepted order is not proof of payment.

## Implementation

- Read a bounded candidate window in canonical accepted date and identity order, with literal search and cursor ordering. Batch-recheck exact consumed checkout consents and canonical order projections for digital and training products. Return a scan frontier even when invalid candidates are omitted.
- The selected purchase displays a payment receipt action only when the existing Finance receipt authority independently verifies the purchase. Unpaid purchases have no receipt action. The destination is the existing private printable receipt, which rechecks authority itself.
- Keep document metadata private, no raw consent, buyer fingerprint or provider payload in projections. No per-row receipt lookups.

## Verification

The initial HTTP test rejected the new purchase kind. Actual PostgreSQL integration now passes 7 tests with 594 assertions (unpaid, timely and late settlement, current verified identity and receipt selection). Actual browser ran against a separate synthetic PostgreSQL schema and a settled training transaction, with one test and 150 assertions: selected purchase, actual payment receipt opened, one client shell on Documents, standalone print page without nested staff/client shells, mobile rendering without overflow or page errors. No actual payment provider, live charge or external data used. Screenshots are private and not committed.

Full regression: fresh PostgreSQL 58 tests, 3,235 assertions, zero missing foreign-key indexes; full SQLite 1,029 passed, 23,666 assertions, 138 skipped. PHPStan zero errors; Vite+ format/lint and module isolation passed.

## Remaining

Retained generated documents and full cross-workbench visual acceptance remain. The receipt action is not an assertion that every accepted purchase is paid.
