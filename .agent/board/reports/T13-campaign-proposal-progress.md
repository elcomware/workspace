# T13 · Campaign proposal progress

## What I did

Campaign results now show the number of explicitly attributed enquiries with at least one linked proposal, including drafts. Multiple revisions of the same enquiry count once. The column does not claim a proposal was sent, accepted, or paid. The equivalent phone card label remains readable. The signed-result display trims redundant textual fractional zeros without rounding or changing stored or exported numbers.

## Checks

RED confirmed the missing result property. SQLite 3 tests / 124 assertions and PostgreSQL 3 tests / 125 assertions passed; scoped PHPStan and Pint, whole TypeScript, frontend check and client/SSR builds passed. Tests cover duplicate revisions, direct and foreign scope, zero and unavailable, role checks and unchanged enquiry/signed-result totals. Independent source review found no data or permission blocker.

## Screenshots

Actual disposable PostgreSQL Chromium EN1440 and FR390 verified two explicitly attributed enquiries, two draft proposals on one enquiry, and one recorded result. Both views rendered with no document overflow or JS errors. No external calls or real customer data. Caption shortened and name column remains readable; actual final browser rerun passed.

## Self-review against the guide

Used existing DataTable and HelpTip; no additional action or invented stage. Marketing-only readers retain previous counts; the new result follows existing signed-result role gate and is not queried for unauthorized roles.

## Data

Read-only aggregate with exact tenant equality, correlated proposal existence and distinct enquiry ID. No CRM mutations, migrations, financial calculations or tracking changes.

## Speed

One grouped query only for roles already authorized to see detailed Sales results. No per-campaign query or provider fetch.

## Questions and gaps

This measures proposals recorded, not actual sending, acceptance or revenue. Consented visit-to-enquiry funnel remains separate work. Hosted checks required.
