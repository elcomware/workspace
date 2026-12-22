# Company calendar · Direction quoted work

## What I did

Connected the explicitly configured company reporting period to a real Direction overview consumer. Non-draft proposals with quoted lines are counted by their creation date (inclusive opening and closing calendar dates) and currency. PostgreSQL gives exact pre-tax quoted line values separately per currency; other engines show exact values unavailable rather than inventing precision. This is not recognized revenue, a tax amount, or a change to accounting-year or payroll boundaries.

The existing integer-year plan, annual KPI and stakeholder target meanings remain unchanged. Unconfigured company reporting years show a setup link only for the existing Access manager, and no cross-entity fallback. Other authorized readers see the period but cannot change the configuration. The card sits beside check-ins rather than adding a large top metric; localized visible check-in confidence and mission/vision labels retain authored content unchanged.

## Checks

- SQLite and PostgreSQL each passed the calendar and company reporting scope: 3 tests / 94 assertions; existing Direction workspace and reporting tests 9 / 89 on SQLite, original query budgets unchanged. Scoped PHPStan / Pint / TypeScript pass.
- July 2026 to June 2027 and scheduled short July 2027 to March 2028 plus April-to-March next year are exercised. Before/exact opening/closing/next-boundary, draft and sibling-tenant proposals, per-currency distinct count, unchanged old plan/KPI/stakeholder slots and independent October legal entity year tested. Ordinary role denied the financial projection; Finance-only sees dates but no settings link.
- Actual English desktop and French 390px Chromium against disposable PostgreSQL showed the configured July dates, exact grouped values and localized confidence; annual route contains the same authorized company period. No horizontal overflow or JavaScript errors. Final visual inspection places the card adjacent to recent check-ins.

## Data / speed / self-review

Only a scoped reporting rule lookup and one grouped quote query for authorized configured organisations. No migration, real data, financial posting or changes to prior target years. Company-wide adoption beyond this explicit reporting view, and authoritative fiscal transition activation, remain separate work.
