# C3c · Atomic exact reviewed order invoice issuance

## What I did

A separate internal Finance-authorized action creates a projectless single-line invoice from the immutable canonical accepted order. No generic draft float calculation or guessed policy. The active seller, buyer/account, currency, accepted line and locale title, approved fiscal tax activation, source reference, rate, half-up ISO minor precision and exact accepted net/tax/gross must match. The existing reviewed draft calculation is reused without enabling the old generic tax application flag. Existing numbering runs once, the exact reviewed application is frozen into the issued evidence row and C3b binds the invoice in the same database transaction.

Repeated same order/activation/due-date operation returns the same invoice and consumes no additional number. A competing unbound draft or issued same buyer/seller/offer/net is held for explicit Finance review instead of creating duplicate revenue. The generic invoice issue action refuses a draft bearing reviewed tax application evidence unless exact freeze/binding path is invoked. A failed freeze, policy mismatch, number or binding rolls the entire creation/issue back.

Dedicated `FINANCE_REVIEWED_ORDER_INVOICE_ISSUANCE` defaults to false. Ordinary reviewed-draft application configuration is unchanged; no config toggled per request. No route, client login, auto-charge, payment, journal posting or delivery granted.

## Checks

- RED: the dedicated order issuance test failed on the missing action before implementation.
- PostgreSQL 17.12, isolated synthetic DB: exact issuance + C3b order billing + existing reviewed tax application/frozen billing projection tests 20 passed / 356 assertions; missing FK indexes 0. Asserted genuine C1 accepted commercial snapshot, protected independent reviewed tax activation, French accepted line title, exact net 1001 / tax 125 / total 1126, matching frozen application, one invoice, one binding, zero journals and payments. Generic application remains false in order-only success.
- Incompatible reviewed rounding returns no draft/application/frozen/binding and leaves the existing number counter unchanged. Explicit competing exact issue reaches issuance but fails the existing order binding and rolls back its number and frozen snapshot, restoring the pre-existing competing draft status/reference; first issued order unchanged.
- SQLite targeted: 1 passed (6 assertions), 3 PG-only skips on initial gate test. PostgreSQL final covers all exact cases including fifth rollback case. No owner database used.
- Target PHPStan 0 on action, issuance service, reviewed tax calculation and fixtures/tests. Touched Pint passed, xmod 0 refs. After actual current main merge 480a75fd, EN/FR canonical catalogues 6035 entries consistent. Hosted exact head required; no workflow/lock changes.

## Screenshots

Backend-only authority, no screen claimed. Finance UI/controller for existing receipt/link review is parallel work. New order issue surface must use this exact service and real reviewed-policy choices; a fake action is not a complete checkout.

## Self-review against the guide

Uses existing numbering and reviewed draft exact arithmetic rather than duplicate pricing calculation or arbitrary rates. Global Finance permission witness, tenant seller and order bindings, audit records for issuing and binding. Existing generic invoices unaffected unless a reviewed application exists, in which case unsafe unfrozen issue is explicitly refused. No module-to-module imports or new layout. Bilingual concise validation. Synthetic tests only: no statutory policy or real receipt claim.

## Data

No new migration. Reuses existing invoices/lines, reviewed application and issued freeze, counters and C3b unique order-invoice link. No automatic conversion/backfill of existing invoices. Nothing written on production. Gated exact issuance must not be activated on an old binary that ignores reviewed amounts; rollback only before operational activation or with reviewed compatible release. Both numbering and freeze roll back if a later C3b bind fails.

## Speed

Uses exact indexed order ID and seller/account/currency invoice scope; preexisting compatible commercial line lookup to protect duplicate invoice creation. One order transaction, no string-to-float conversion or repeated workspace read. Existing draft line single-line validation, reviewed activation and exact frozen lookup. No batch public read or cache invalidation added; not a checkout performance claim.

## Questions and gaps

- Explicit staging configuration requires `FINANCE_REVIEWED_ORDER_INVOICE_ISSUANCE=true` only after authorized accountant-reviewed policy activation with matching accepted terms and actual seller currency; existing estimate configuration must allow reviewed policy. No official tax rate or default rounding guessed. No staging changes.
- Future trusted buyer-intent digital automation may invoke the same exact issuance authority only through distinct approved system/buyer workflow, never a fabricated or borrowed staff identity. Canonical order ID remains shared. C6 verified provider capture and clearing accounting, refund/dispute holds and fulfillment are independent gates. No real provider, payment or payout is tested here.
- Conservative duplicate protection can require Finance review even if a similar unbound buyer invoice was for another work item; explicitly link the correct prior reviewed invoice or resolve duplicates before new issue. It does not duplicate an unbound invoice. Existing generic reviewed draft issuance remains off/fail-closed.
