# C5 — Guarded continued-hold release workbench

## Scope

The existing dispute register now recognizes independently released cases and offers a separate attached hold-release tab for continued/released cases. The selected inspector presents only redacted latest and recent release-review metadata (up to ten request entries), with a compact shared native modal for a new request or independent review. Pending, declined and expired requests do not lift a hold. Only the exact continued case may be released by its designated independent reviewer using an opaque short-lived server-side review handle. Original case evidence remains separate. No payment, refund, ledger, delivery or entitlement control is present.

Both the options/request path and approval authority use the actual integrated refund restriction. Pending/approved refund reservations block access-hold release; a reviewer may decline a release request without changing the hold. The backend revalidates exact scope and current billing at actual decision time. Broad register rows and selected metadata never include internal binding, source evidence or private reason; the actual reviewer sees the controlled reason in the protected review dialog.

## Verification

- Actual synthetic PostgreSQL on merged manual refund guard tree: 14 passing tests, 379 assertions across dispute register/route, continued release and manual refund restriction. Missing foreign-key indexes: 0.
- Test-first missing projection failure observed; scope/reviewer/opaque witness and actual active refund reservation regressions.
- Scoped PHPStan zero errors; TypeScript and client build succeeded, scoped frontend lint/format passed, canonical EN/FR regenerated.
- Actual Chromium verified real request from English 1440px light desktop and independent approval from French 390px dark phone. Final case marked released, active hold count zero, no horizontal overflow or page errors. Four synthetic-only screenshots cover request, pending, confirmation and final release. No new actual financial effect.

## Operational boundaries

Uses the actual merged refund restriction prerequisite, never a permissive fallback or guessed payment state. Release means this case only; other case holds and settlement/fulfilment authority remain independent. No live provider request, monetary operation, production activation or owner data mutation. Full hosted CI required.
