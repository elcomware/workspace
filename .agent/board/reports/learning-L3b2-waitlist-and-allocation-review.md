# L3b2 — Training waitlist and allocation review

## Delivered

- A verified buyer whose offering is full receives a waitlist reference, not a claim code or payment permission. The waitlist consumes no capacity. Buyer can check the same order and obtain codes only once explicitly promoted to a seat hold.
- Authorized independent learning manager can promote an expired/waitlisted/late settlement, retain the waitlist or refer the case to Finance. Capacity, exact order, buyer, current payment/hold and offering checks are revalidated under organization locks; stale revisions and self-decision rejected. Immutable decision history, reason and audit, no automatic refund.
- Staff allocation review workspace with bounded server-paged queue, one selected settlement check (no per-row financial query), history and dark-backdrop decision dialog. No participant fingerprint, claim code or receipt evidence in staff responses. Buyer uses the existing shared connected tabs and explicit do-not-pay waitlist message.

## Verification

- Actual PostgreSQL: all 25 Learning tests, 737 assertions; zero missing foreign-key indexes. Second accepted order waitlisted while capacity occupied; original hold expires, second explicitly promoted; first late verified payment cannot overbook and is referred to Finance without altering settlement. Stale decision denied, unauthorized participant cannot access queue.
- Scratch paid browser database upgraded with the new decision-history migration. A real second accepted synthetic order entered waitlist, claim code withheld. Staff UI denied promotion because the first seat was occupied, then recorded a reasoned waitlist decision. Twelve EN/FR light/dark desktop/mobile views checked, no overflow/browser errors. No live payment or email.
- Full local suite: 1,020 passed, 22,862 assertions, 126 skipped; PHPStan, Pint, TypeScript, client/SSR, formatter/lint, module isolation 0 references, token check and 6,822 EN/FR translation keys green.

## Remaining

Cohort session timetable and attendance, learning agenda, instant digital training checkout rather than fixed request, registration email outbox, combined document registry, media playback/backup and retention. No live deployment.
