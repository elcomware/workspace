# M3 · Public contact details without setup placeholders

## What I did

The public footer displayed seed-only `[Street address]`, `[PO Box]`, `+228 XX XX XX XX` and `contact@elcomware.example`. Keep these editable in the staff contact record, but remove known setup address tokens and hide the reserved placeholder phone/email from the published contact projection. The city and genuine published address/telephone/email remain. The site contact component renders only valid contact links, not placeholder explanatory text. The shared published projection is also consumed by new stationery/proposal defaults; historic document versions and stored contact values are not rewritten.

## Checks

- Targeted red: expected `Lomé, Togo`, got `[Street address]\n[PO Box] · Lomé, Togo`.
- Targeted green SQLite: 2 tests, 93 assertions, including staff record retention, EN/FR public response, draft isolation, configured republish, and social profile validation.
- Pint pass, PHPStan zero errors, npm check and TypeScript pass; production SSR build succeeds.
- Actual Chromium footer: 12/12 combinations EN/FR, 1440/1180/390, light/dark. City remains visible, placeholder text and fake actionable links absent, correct theme. Initial screenshot selector matched the invitation and footer; narrowed to the footer and reran. No external submissions.

## Screenshots

Private QA evidence contains 12 footer captures plus index.html; all inspected together. The footer remains readable on desktop and mobile, with the public contact route and existing configured social profile intact.

## Self-review against the guide

No new hardcoded real business contact values, stored data changes, or speculative policy. It is a projection correction using existing brand markup and settings. Actual contact values remain configurable by the organisation.

## Data

No migrations or seed changes, no production records touched. Synthetic local fixtures only.

## Speed

No extra query or cache; filter already loaded published contact fields.

## Questions and gaps

Real production contact details, legal pages and marketing sign-off remain owner configuration/release gates; this change does not claim readiness or deploy anything.
