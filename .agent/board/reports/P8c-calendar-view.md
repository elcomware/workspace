# P8c.2 · My Work calendar

## Delivered

Private Calendar link from My Work; month, week and agenda, date jump, today and period navigation. Bounded results use encrypted, expiring, canonical cursor tokens scoped to viewer, tenant, membership and exact window. The browser receives only the authorized event projection; no private notes or raw cursor. Calendar remains within the My Work sidebar selection.

## Verification

Fresh SQLite and PostgreSQL 17 calendar tests covered invalid dates, private records, pagination, cross-member/view and tampered tokens. Combined SQLite and PostgreSQL 17 calendar and My Work HTTP: each 7 tests, 182 assertions. PHPStan, Pint, frontend check, TypeScript and SSR build passed. Actual authenticated Chromium on synthetic data: English desktop month/week/agenda, next and today, French dark 390px agenda with no overflow or JS errors, and real assigned delivery link. Visual inspection confirmed compact responsive agenda, cream/dark tokens and category tones.

## Limits

No external provider calls, connection, delivery or Google synchronization. Pinned event date is preserved; only assigned tasks link to their authorized work destination. No deployment.

## Review correction: authenticated browser history

Independent review found a separate client history privacy issue beyond HTTP no-store. Reproduced in Chromium: both My Work and Calendar placed personal titles in raw history state and sign-out then Back recovered three private entries. Now authenticated Inertia page history is encrypted using its native implementation, with native history-key clearing on a new session or changed actor. Regression tests and actual browser confirm encrypted, non-plaintext state, zero private entries after sign-out and Back, and no old personal entries after a second account signs in and goes Back. This covers same-tab actor/session transitions; it is not a claim of remote erasure from another already-open browser tab.
