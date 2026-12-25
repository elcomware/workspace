# L3b1 — Paid training reservation and participant claim

## Delivered

- Explicit staff mapping of a draft offering to a currently reviewed catalogue training purchase policy. Paid and free approval paths cannot substitute for each other. Freeze the exact offer/policy/publication/seller/currency/amount, staff-selected hold duration and self-paced access days or cohort dates.
- Reserve one seat against a verified accepted fixed-request training order before payment. Current authoritative buyer identity and organization locks, one order/line per seat, capacity includes unexpired holds, and expiry immediately releases the hold. Distinct verified participant redeems a private opaque code (only hash and email fingerprint retained), no token in URLs, no new staff or client account.
- Claim only after Finance confirms exact full settlement and no dispute hold. Late settlement, unavailable capacity, duplicate participant or closed course requires review instead of overbooking. Paid course access rechecks current settlement/holds; historical independent transcript and credential rights remain.
- Actual staff dialog, paid offering summary and existing single client portal reserve/claim tabs. No separate provider, card collection, external email or real payment. Fixed-request training purchase is now supported; instant digital training purchase policy/checkout and reviewed late allocation remain separate.

## Verification

- Local suite: 1,020 passed, 22,862 assertions, 126 skipped (includes two exact PostgreSQL commerce tests). PHPStan, Pint, TypeScript, client/SSR build, formatter, lint, module isolation 0 references, tokens and 6,801 translation keys.
- Fresh PostgreSQL: actual reviewed accepted order, real bank receipt review, correct buyer/participant, no grant before payment, replay, occupied seat, late settlement and dispute denial/restore. 25 Learning tests/719 assertions passed; final focused late-seat check 2 tests/76 assertions. Additive existing scratch migration and foreign-key index audit clean.
- Real PostgreSQL-backed browser: staff selected reviewed training offer and opened paid registration; distinct buyer held seat, participant could not enter until an independently reviewed synthetic receipt was confirmed, participant claimed and opened the native course. Staff register showed one claimed seat. Thirty-six responsive staff/buyer/participant views at 1440, 1180, 390 EN/FR light/dark plus claim tabs; no overflow or browser errors.
- Synthetic order 1,126 XOF only a test fixture, no production price or payment. Private screenshot gallery retained outside GitHub.

## Remaining

Late allocation/waitlist manager decision, automated registration confirmation delivery, native digital training checkout, cohort sessions/attendance/agenda, unified document registry and storage/backup lifecycle. Do not publish a real offering or enable a live provider based on these tests.
