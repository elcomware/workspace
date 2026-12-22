# T10 · Fixed assets register

## What I did

Three real totals now sit in a compact strip at the left rather than filling the desktop. The register stays full-width. Labels distinguish acquisition cost, accumulated depreciation and net book value; this is not a market valuation. A concise localized help tip explains the last value. On phones, the asset card exposes its actual net book value.

## Checks

Existing Finance pages and currency integrity suite SQLite 19 tests / 485 assertions. Whole TypeScript, formatter/lint and client/SSR builds passed. Independent review confirmed original amount data, access and sort values unchanged; localized help aria label corrected.

## Screenshots

Actual seeded PostgreSQL EN1440 and FR390 dark Chromium: F CFA 1,260,000 cost / 0 depreciated / 1,260,000 net unchanged. Desktop compact strip and French phone net field visually inspected, localized help accessible name verified. No document overflow or JS errors.

## Self-review against the guide

Shared icon tiles, existing palette and chiselled surface, compact desktop and phone structure. Existing table provides search, column picker and CSV; no extra action or duplicate metric. No shared styling selectors changed.

## Data

Display-only labels, layout and phone field prioritization. No calculations, amounts, permissions, finance route, posting, records or database changes.

## Speed

No extra query, stored data or provider I/O.

## Questions and gaps

This scope is the fixed-assets register only. Hosted checks required before merge.
