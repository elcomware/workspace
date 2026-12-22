# T14 · Bounded support history in the client portal

## What I did

The client Support screen loads at most 20 visible replies for the selected ticket. Other client views get ticket summaries without replies. Older replies use a stable time-and-ID cursor, scoped to the current client grant and ticket. Existing client reply submission is unchanged. Historical attachment links still work when the visible reply and Media permissions authorize the same asset. The staff preview, staff history service, Support counts, and client project conversation are unchanged.

## Checks

Exact detached base: `3d1392345f78a6e081db33d0e3200cfddb0ed5e8`. SQLite red (before route wired): expected 200, got 404. Green: Portal/Support feature tests 4 passed, 273 assertions, including the exact historical attachment via a fake Media contract, denied internal and unavailable files, same-project different active grant, tied times, and revocation. Scoped PHPStan: zero errors; Pint dirty files: pass. Root corrected oversized project/ticket/asset strings (404) and malformed cursor JSON (422); exact SQLite and PostgreSQL client+staff history 2 tests / 206 assertions each. Whole frontend static checks, TypeScript and production client/SSR builds passed. Independent source review passed.

## Screenshots

Actual Chromium with a disposable PostgreSQL fixture passed EN1440 and FR390: 25 visible same-timestamp replies, latest 20 and older 5, stable older window across 16-second live polling, latest restores, private staff note absent, distinct active sibling grant on same project returns 404. French Open status displays Ouvert; one New request action remains in Support rather than duplicates. No JavaScript errors, overflow, off-origin requests or real data. Verified actual fallback from client navigation. Synthetic screenshots and log retained in evidence.

## Self-review against the guide

Existing shared SupportThread UI and its localized keys are reused without changing staff history. The new portal JSON returns only the client-visible fields and uses private, no-store. No locale changes.

## Data

No migration or model writes in the new read endpoints; no changes to roles, grant resolution, existing Portal writes, Media policy or signed-out behavior. Tests used fixture records and faked Media downloads. No production data, accounts or mail.

## Speed

Non-selected client tickets do not eager-load replies. Selected/older queries read a maximum of 21 visible rows for a 20-row response and cursor. Historical attachment lookup walks only attachment-bearing, non-internal replies for one already scoped ticket in batches of 100, checking Media access only for the matched asset. No latency claim.

## Questions and gaps

No new writes, no real provider/customer data. Client ticket summaries and separate project conversation are not paginated by this slice. Hosted checks required.
