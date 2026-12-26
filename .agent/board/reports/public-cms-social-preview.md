# Public CMS — authoritative social-sharing image

## What I did

- Fixed a reproducible missing/duplicate social image in the raw public HTML. The server now resolves the exact published editorial route and language's social image, then its published cover, then the configured public default. The projection is validated against the currently published media directory and is absolute.
- Preserved a single server-provided value for Blade's non-SSR fallback and Inertia SSR/client hydration. Removed generic tags that preceded the CMS-specific tag and removed guessed width and height. Locale media metadata stays internal; no public API shape changes or extra per-entry database calls.
- Reused the existing one-batch media lookup and the homepage/story feed closure. Drafts, withdrawn media and foreign/private copies never supply a social image.

## Checks

- SQLite full final suite: 1,065 passed, 24,942 assertions, 140 skipped (1,205 total). The first intermediate parallel run overlapped a source edit, so the exact final suite was rerun.
- PostgreSQL: 10 passed, 413 assertions, zero missing foreign-key indexes.
- PHPStan zero errors; Pint passed; TypeScript, client and SSR builds passed; Vite+ 1,579 formatted, 622 linted.
- Raw HTML test proves only one exact OG image in English and French, draft remains unpublished, French-only publication updates French independently, and withdrawal falls back to the public cover/default.

## Screenshots

Real synthetic Chromium English 1440px and French dark 390px, with actual Node SSR and PHP requests, verified one exact absolute OG image in raw HTML and hydrated head, server-rendered main content, image HTTP 200, no overflow or browser errors. Synthetic geometric images only.

## Self-review against the guide

Public editorial route and currently published media remain authoritative. No frontend fallback precedes published metadata. Shared CSS and appearance remain unchanged.

## Data

No migration, new table, production deployment or actual publication.

## Speed

The already loaded published revisions supply language metadata; media versions are deduplicated in the existing batch. No per-entry storage call.

## Questions and gaps

Review visible cover localization independently of social metadata, and remove or explicitly assign remaining authored bundled public content such as related resource promotions. No claim that all CMS authoring sources are complete.
