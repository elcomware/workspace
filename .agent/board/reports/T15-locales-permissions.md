# T15 · Localize the language builder and permissions

## What I did

Translated the language builder’s controls, status counts, instructions, five settings tabs, field names, preview labels and local validation feedback in English and French. Permissions now localizes role actions, counts, access instructions, search, empty state and discard/save controls. Aria text uses the same localized labels rather than English-only names.

## Checks

Exact base `7d83f9f523945596b1c327d15c800c336a222a99`. Publishing and Access SQLite feature suites: 39 passed, 822 assertions, 1 skipped. Whole frontend check: 750 files formatted, 405 linted, no warnings or errors. Full TypeScript passed; exact production build 3.48 seconds. Clean diff. Each language has 137 added keys, tested as additive overlays on the exact base catalogs.

## Screenshots

Actual Chromium English desktop 1440 and French phone 390. Tested all five language tabs, canonical en-GB/fr-FR tags and current XOF/calendar/grouping options, identical preview output when switching the admin language while still previewing en-GB, and local add/cancel. Tested permission role selection, a synthetic authored code/description unchanged, filter, local check/discard, singular French count and empty filter. No document/role/publishing writes, off-origin requests, JavaScript errors or page overflow. Four screenshots and the fixture are included.

## Self-review against the guide

Short French labels and count phrases, and localizable help names. No styling/layout changes. User-authored names, descriptions, phrases, and translations remain untouched. Existing translated entries remain unchanged.

## Data

No server policy, route, database, locale-code, permission-code, locale data normalization, default, or formatting logic edited. Calendar/currency labels are translated for the admin interface; values and sample formatting stay canonical. The client-side locale list validator only accepts a display translator; its rules and fallback English output are unchanged. Tests used only synthetic records.

## Speed

No new network calls, queries, writes, or dependencies. No latency claim.

## Questions and gaps

Server-supplied validation payload messages outside these two screens were not changed. No hosted CI claim.
