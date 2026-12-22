# M3 · Published offer source hints in real Contact enquiries

## What I did

Same-origin public referrers may provide a bounded exact `offers/<alias>` hint plus explicit EN/FR source locale. Keep it separate from the contact form's language. Server checks the shared published offer eligibility and language for the configured organisation, using the same feed already required for selected offers. Only a successfully resolved bound Catalogue identity is recorded as a source; malformed, absent locale, draft, foreign, ambiguous, missing or retired offers remain neutral. Do not reject or discard valid enquiry text merely because an offer has been retired.

The request digest uses the submitted hint before mutable publication filtering, preserving the original legitimate submission on retry even after retirement. Historic reporting admits only the bounded source path with server-recorded positive Catalogue identity and valid source locale, not arbitrary visitor paths. It is a recorded referring-page hint, not proof of a unique visit or revenue. Existing fixed-source behavior is preserved; no new tracking, cookies or external outreach.

## Checks

- Red: actual public contact test did not record offer source.
- Targeted SQLite and isolated PostgreSQL: 10 tests / 264 assertions each. Valid EN/FR source, distinct contact locale, malformed/absent locale, forged marker, foreign, retired, missing translation and unsafe route hints, historical retry and conflict, reporting neutral bucket and exact scope. Existing static-source and alias tests pass.
- Actual Chromium on isolated seeded PostgreSQL, unique synthetic offer created in both languages: EN and FR genuine contact submit each HTTP 201 with intended offer and source language. Retire the same offer after the third Contact page opened; submitting still returns HTTP 201 and displays the success panel. Direct database verification: three genuine receipts, two valid historical source events, retired enquiry text preserved, retired selection and source omitted. No external requests, emails or live form submissions. Earlier QA harness had generated-code and response-body wait issues; corrected with explicit synthetic Catalogue code and actual browser success panel plus DB receipt verification.
- PHPStan and Pint passed; frontend formatting/lint and production web/SSR build passed. Exact hosted CI and independent review required.

## Screenshots

No visible layout modification. Existing offer and Contact prefill browser gallery is in the preceding M3 evidence; this slice verifies the actual submitted workflow and reporting data rather than claiming additional visual coverage.

## Self-review against the guide

No public internal Catalogue ID or user information leakage. Report includes only grouped bounded source path, enquiry/opportunity counts. Historical grouped hints stay historical; no conversion/revenue assumptions. Explicit locale requirement avoids turning malformed hints into an apparently verified source.

## Data

No migration, seed or production records touched. Actual QA creates and retires only uniquely named synthetic offers and uses reserved example addresses with array mail in loopback `elcomware_freshcheck`; guards reject other environments. No external communication.

## Speed

Reuse one published-offer feed for selection and source validation; no per-offer database query. Existing report grouping extends a constant-size predicate, without per-source calls. No cache or index change.

## Questions and gaps

This closes the planned offer-specific discoverability and acquisition handoff, not all marketing/CMS/editor screens, production privacy configuration, measured load or staging deployment. Browser does not retain cross-page tracking or invent referrers if none are supplied.
