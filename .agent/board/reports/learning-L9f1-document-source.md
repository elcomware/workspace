# L9f1 — Owned learning document source

## Scope

Real metadata for the common client document register, not a second learner account or a dummy visible route. Learning owns its certificate, completion and transcript entries. Other modules will supply their own authorised document kinds through the same bounded source contract.

## Implementation

- Shared entry, kind and cursor contracts sort document candidates by actual calendar date, kind and ID descending. The fixed SQL column expressions and escaped literal search keep the cursor a paging position, not an access grant.
- A verified learner can list their actual recorded completions, ready certificate artifacts (including historical superseded/withdrawn files), and transcripts for courses with their own assessment attempts. Dates come from issued/recorded/access records, not fabricated generation dates. The list does not claim current certificate validity merely because bytes were rendered; existing authorized preview/download/verification endpoints remain the authority.
- Each kind reads at most 21 rows with fixed queries. No storage paths, answer contents, assessments of another learner or named-participant records on the buyer's account.

## Verification

Initial focused test failed without the source; corrected regression passes 527 assertions. It checks actual owned types, foreign learner denial, historical certificates after suspension, stable cursor split and merge, literal search and identical three-query result size when 30 other fully assessed learners are added. Fresh PostgreSQL: 54 tests, 2,788 assertions, zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,606 assertions, 138 skipped. PHPStan, Pint, Vite+ and module isolation passed.

## Remaining

The common document register UI is not enabled by this source-only step. Project and finance scopes, retained purchase documents and selected authorized preview will be integrated in subsequent checked slices; no invented receipt or browser claim.
