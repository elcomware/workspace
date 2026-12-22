# M3 · Published offer sitemap

## What I did

Unify exact public offer route eligibility across the detail page and sitemap. The helper rejects malformed aliases, unbound Catalogue records and duplicate aliases even if an adapter regresses, preserving case and numeric aliases. Languages require authored published titles. The sitemap extends existing canonical fixed and custom-page URLs with eligible published offer detail URLs only; hiding an offer removes its URL. The same helper is available for the subsequent verified enquiry attribution slice.

## Checks

- Red: published sample detail URL missing from `/sitemap.xml`.
- SQLite and isolated PostgreSQL targeted public alias and SEO suite: 9 tests, 295 assertions each. Includes two published languages, absent language, hidden, draft, foreign, duplicate, unbound, malformed and numeric aliases; fixed sitemap and real misses remain valid.
- Pint and PHPStan passed. Exact hosted Actions and independent review required.

## Screenshots

No visual UI change; Laravel HTTP tests exercise real sitemap and detail routes. The preceding detail slice includes browser evidence.

## Self-review against the guide

One eligibility rule shared by readers; no new external URL, metadata claim or user input accepted as authoritative. No unrelated Catalogue behavior changed.

## Data

No migrations or data changes; synthetic test records only.

## Speed

One authoritative published feed read in the sitemap, and one bounded in-memory pass over already published entries to discard duplicate aliases. No per-offer lookup or cache.

## Questions and gaps

Dynamic source attribution from offer detail to submitted contact brief and verified reporting remain separate. No production deployment or public indexing request.
