# CMS — Published service promotional copy

## Delivery

The service editor now exposes five optional language-specific homepage fields: slideshow heading, link label, link description, example heading and caption. The published service revision supplies them; unpublished edits do not leak. Existing service titles and summaries provide the fallback for missing slideshow/link copy; examples are omitted when not authored. Public service imagery prefers the published cover. No change to reviewed production manifest, existing content, or lockfiles.

## Verification

Red test demonstrated missing authoritative fields. Actual authenticated CMS HTTP publish/draft/publish test passed 1/17; PostgreSQL public publication/import suite 6/371; final SQLite 1050 passed, 24,427 assertions, 140 skipped. Removed 15 fixed copy literals and updated the exact translation coverage inventory; 14 translation tests/167 assertions passed. PHPStan 0, Pint, TypeScript, SSR build, whole VP, token and isolation checks passed. Actual Chromium four desktop SSR/phone interactive EN/FR cases verified published text, omitted unfilled example and no draft leak; actual CMS editor saved and reloaded edited draft without changing public output. Screenshots reviewed. Synthetic fixture lacks production media assets, and existing missing-source SSR warnings still need separate review.

## Remaining

Configurable utility and rail navigation placements, further public source audit and production content/media approval. No live deployment, real customer data or payment provider setup.
