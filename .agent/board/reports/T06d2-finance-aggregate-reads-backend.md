## What I did

Connected Finance overview overdue totals, the authorized Finance priority list, and receipt reads to verified frozen billing evidence. This slice changes read presentation only.

- If a selected overdue group includes a frozen invoice, it uses verified decimal balances. Missing or inconsistent evidence or incompatible currencies make that subtotal unavailable rather than returning a partial total, zero or an old float.
- Authorized priority amounts and receipt read metadata use exact decimal strings. Existing legacy numeric props and operational actions stay unchanged.
- Finance and Access management determine whether protected exact fields are loaded. Other members retain invoice identities, row counts and legacy values, but the new reviewed amount is unavailable. Their queries do not fetch reviewed totals or review evidence.

## Checks

| Check                                | Actual output                                                  |
| ------------------------------------ | -------------------------------------------------------------- |
| Test first                           | PostgreSQL failed on missing exact receipt read metadata.      |
| Final PostgreSQL 17 synthetic matrix | 18 passed, 679 assertions; missing foreign-key indexes: 0.     |
| Final in-memory SQLite               | 9 passed, 340 assertions; 6 intentional PostgreSQL-only skips. |
| Scoped Pint / PHPStan / whitespace   | All passed; static analysis 0 errors.                          |

The synthetic aggregate keeps 10000000000000099.2309 across one near-limit frozen balance and a legacy invoice, and preserves the 0.0001 exact receipt. A mismatched currency or altered issued reference prevents the exact subtotal. Tests verify that both invoice identities remain present for the ordinary scope while protected fields are not fetched, and that unauthorized priority access does not receive Finance rows.

## Screenshots

Backend only. The prior synthetic register screenshot showed the unresolved compatibility KPI mismatch. Finance KPI, ageing, project totals and receipt UI require a separate client snapshot.

## Self-review against the guide

The existing general Finance member view remains available, including the existing legacy data. This is not an expansion or a policy review of that historic visibility. The new reviewed amounts use Finance and Access management permissions. No route, issue, payment, ledger, posting or official action was changed.

## Data

No migrations, real financial rows, owner database, new seeds, external calls or deployment. All values used in evidence are fictional.

## Speed

The verified path is batched over already scoped invoice IDs. Legacy-only and restricted reads do not load protected snapshot amounts.

## Questions and gaps

The exact Finance client remains separate. Portal, Reporting, Integrations, issuance and exact settlement remain unreleased.
