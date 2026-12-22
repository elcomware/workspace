# Access · Staff invitation redemption

## What I did

Gave staff invitees a standalone Elcomware card matching the client invitation pattern, without workspace navigation before joining. A current invitation shows the exact organisation, role, invited address and locale-formatted expiry only to the matching, verified account. Wrong-account and unknown links show the same generic page. Matching expired or already accepted links show a short recovery message without invitation details or an actionable token in their presentation props.

The existing acceptance route, verification, authority, membership and audit decisions remain unchanged. While accepting, the button is disabled and a second submission is ignored. Any acceptance error in the page is generic and gives a clear next step.

## Checks

- Before the fix, the focused PostgreSQL regression failed because a terminal invitation still exposed its token in the page props. Actual Chromium confirmed the default workspace shell and that the generic terminal screen hid details visually but retained them in serialized invitation props.
- After the fix, the new presentation regression and existing staff invitation suite passed on PostgreSQL 17 and SQLite: 5 tests and 301 assertions each, including the verified/unverified and wrong-account cases.
- Actual Chromium at 1440, 390 and 320 px showed the exact authorised destination, role, address and expiry in English light and French dark, with the accept action in view and no horizontal overflow. Wrong-account and unknown pages matched; expired/accepted payloads contained no invitation details or actionable token.
- Two same-turn submit attempts produced one authenticated request, a disabled busy button and a successful redirect. PostgreSQL confirmed one active membership and one role grant for the synthetic invite. Private no-store and no-referrer headers remained present.
- Whole TypeScript, scoped Vite+ format/lint, CSS token audit, PHP syntax/Pint/PHPStan and `git diff --check` passed. See the exact pull request for hosted CI.

## Screenshots

Actual before captures: `staff-invite-before-fr-dark-{1440,390,320}.png` and `staff-invite-before-en-light-1440.png`. After: `staff-invite-after-en-light-{1440,390,320}.png`, `staff-invite-after-fr-dark-{1440,390,320}.png`, and the wrong-account, expired, busy and accepted captures. The final replay is in `staff-invite-after-run.log`.

## Self-review against the guide

Reuses the Elcomware wordmark, v11 card and buttons, compact fields and meaningful status text. No duplicate staff navigation, no role assignment controls and no API data presented for an unavailable invitation. Only the current matching invitation is actionable, and the destination is explicit before the user accepts.

## Data

No migration, real invitation, email send or owner account was used. The browser rehearsal created invitations directly inside an isolated PostgreSQL fixture, with a non-delivering mail driver. Test database and synthetic storage were removed.

## Speed

The closed presentation states no longer load the invitation’s organisation or role relationships. No additional query was added for an authorised, current invitation; the existing two relationships still load after the privacy gate. No production throughput benchmark was run.

## Questions and gaps

This changes staff redemption presentation only. Staff invitation creation and email delivery, and client invitation redemption, are separate surfaces. No live email delivery was tested.
