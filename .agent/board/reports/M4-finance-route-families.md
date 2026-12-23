# M4 · Finance route-family entry points

## What I did

Separate normalized Finance overview, banking, books, invoices and reports entry points using shared FinanceFrame. Preserve the existing URLs, selected legal entity, authorization, financial content and legacy report guards. No changes to posting, settlement, accounting math or schema.

## Checks

- Exact hosted PR #260 source 29acdeda4179f27e87b6caa0c98f496c28e103aa, [run 51304345658](https://github.com/elcomware/workspace/actions/runs/51304345658): success. Pest 24 skipped, 741 passed (16758 assertions); PHPStan [OK] No errors; Pint PASS 1708 files; VP 929 formatted, 457 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. SSR, TypeScript and fresh PostgreSQL successful.
- Integrated local SQLite 749 passed, 24 expected skips, 17,282 assertions; focused compatible PG 25 passed, 1,173 assertions. Existing FinancePagesTest SQLite driver precondition kept unchanged; actual PG browser used for route families.
- Actual EN 1440 and FR 390: books/journal/ledger, invoices, banking, reports and overview through real Inertia links; entity preserved. Same component partial and stale component response verified, no overflow/unexpected writes.

## Screenshots

EN desktop and FR mobile actual route families captured. Complete width/state/role screenshots remain an integration gate.

## Self-review against the guide

Maintain scoped controls and menu hierarchy; no transaction semantics or permission changes. Shared frame preserves existing visual system.

## Data

No migrations, posting or real records. Isolated synthetic DB with login/preferences only.

## Speed

Reports chunk approximately 243 KB raw/75 KB gzip → 83 KB/25 KB in integrated build; actual mobile Finance transfer 276,296 JS bytes (still over 250 KiB target). Further staff asset improvements and CSS budget remain open.

## Questions and gaps

Report-only final hosted check, full integration and actual staging acceptance. No production-readiness claim.
