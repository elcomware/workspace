# T15 · Website CMS and Offers register localization

## What I did

Localized register controls, summaries, filter option labels, state chips, help and empty content in the shared CMS list. The workspace language now determines which authored title is displayed first; the other authored translation remains visible and both remain searchable. Missing titles have a clear translated hint instead of a duplicate fallback. Gallery abstracts identify the actual displayed language for assistive technology.

## Checks

Existing Publishing and Catalogue suites SQLite 14 tests / 301 assertions, whole formatter/lint, TypeScript and client/SSR passed. Independent scope review found no editor, permissions, stored title or route changes; corrected abstract language attribute.

## Screenshots

Actual synthetic Chromium EN1440 and FR390 for Website CMS and Offers: both-title order switches only with workspace language, bilingual search finds the same entries, content type uses original canonical value, gallery/list toggles operate, no JS or horizontal overflow. Additional synthetic Inertia response with English-only summary verified that French gallery marks fallback lang=en. No external requests or actual publications.

## Self-review against the guide

Existing chips, thumbnail grid, controls and actions preserved. Concise translated labels and language-aware authored content, no duplicate user data and no fake actions.

## Data

Display-only list scope. Canonical statuses, kinds, routes, editor content, URLs and stored language values unchanged. No writes or permission changes.

## Speed

No extra queries, network requests or dependencies.

## Questions and gaps

Editor and preview details outside the shared register list retain existing behavior. Hosted checks required.
