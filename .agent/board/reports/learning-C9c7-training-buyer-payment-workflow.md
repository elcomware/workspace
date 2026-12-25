# C9c7 — Native training buyer payment through the existing client portal

## Scope

An accepted native training order can use the existing single client-portal
payment route, with the same reviewed sandbox provider, durable workers and
one-shot browser destination as digital purchases. The route uses a
separate exact training buyer witness, never a forged digital intent.

## Implementation

- Resolve one current training reference against the canonical accepted order
  and buyer authority; deny another user or staff membership. Keep the
  original bounded digital intent index intact.
- Finance can prepare, request, dispatch and release native training service
  checkout only through exact reviewed training purpose evidence. Digital
  software/template release preflight remains unchanged. No provider I/O in
  HTTP.
- Once the server has released a session, confirmation can reconcile real
  provider evidence after seat expiry. The browser-return status cannot
  mark an order paid. A late verified payment is accounted for without
  granting a course.

## Verification

Two actual PostgreSQL HTTP/worker integrations passed 182 assertions after
the initial route-not-found failure. Both exercised ordinary buyer
start/replay, two durable queue workers, controlled one-use redirect,
browser return, authoritative refresh and accounting completion. Timely
self purchase yields one actual active grant; late released payment yields
one verified payment, zero grants and review-required seat. Another verified
account cannot access the order. Synthetic provider only, no real funds.
PHPStan, Pint, Vite+ and module boundary passed.

Fresh PostgreSQL: 52 passed, 2,476 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,481 assertions, 136 skipped (including PostgreSQL-only cases).

## Remaining

The native offering quote and explicit consent/order interface, unified
buyer purchase list, participant recovery and course entry paths still
need integration and actual browser/visual review. Real provider onboarding
and deployment remain separate.
