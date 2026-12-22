# T15 · Organisation and Hiring language

## What I did

- `OrgChart.tsx`: translated the chart title, hierarchy and grouping controls, counts, search and accessibility text, while preserving grouping IDs, authored labels and employee records.
- `Hiring.tsx`: translated pipeline heading, actions, metrics, position form chrome and the separate display headings for Postes/Candidatures. The visible hiring status uses contextual translations in rows/facets; status keys remain unchanged. DataTable CSV filenames, column labels and raw values were deliberately retained.
- Supplied 55 additive key pairs in `en-keys.json` and `fr-keys.json`. Common keys such as `Department`, `Open roles`, and `Group by` use their existing catalog values. Patch does not edit catalogs; only the isolated client proof overlays these maps.

Baseline: exact-main-7d83 archive. Original scoped blobs are OrgChart
`fc0624a6cb3ded6e5eb50e38e13fffb8841a92e9` and Hiring
`8494d9aaafa5a561c644be2f44df136fbf45e437`.

## Checks

| Check      | Scope                                                   | Result                                                                                                                                                                                                                                                   |
| ---------- | ------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Vite+      | Two changed components                                  | All 2 files correctly formatted; no warnings or lint errors                                                                                                                                                                                              |
| TypeScript | `npm run types:check`                                   | Exit 0                                                                                                                                                                                                                                                   |
| Vite build | `npm run build:ssr`                                     | Client and SSR exit 0                                                                                                                                                                                                                                    |
| Chromium   | EN 1440 light and FR 390 dark using synthetic workspace | Both preserve canonical Organisation grouping, search and no-results, open New position and return, retain careers href and default written stage values; byte-identical Positions.csv across both locales; no document overflow, writes, or page errors |

## Screenshots

`workspace-resume-evidence/t15-people-org-hiring/index.html`: the two changed
screens at EN1440 light and FR390 dark. Captures inspected.

## Self-review against the guide

Only display strings in these two surfaces. No provider, data, shared layout,
new navigation, date formatter, draft field defaults or write logic changed.
French Hiring DataTable headings/status now display as Postes, Candidatures,
and Ouvert; column captions and export-related title announcements that
currently share the CSV configuration stay unchanged. Existing deeper review
steps are outside this slice.

## Data

Only an isolated copy of the existing synthetic SQLite fixture. No real People
records, mail, new migrations, permissions or form writes.

## Speed

No query, cache, index or queue changes.

## Questions and gaps

DataTable can separate a visible heading from its CSV title, and status display
from a raw value, but cannot currently separate a column caption from its CSV
header. Translating the remaining column captions without changing exports
would need a separately scoped additive shared interface.

### Independent review polish

Both translated HelpTips now have explicit localized accessible names, not
the shared English prefix. In the Org Chart, “Unassigned” is preserved: the
People projection sends the same plain string for a missing unit/team and
an authored unit/team of that name. Translating on that string would change
authored data.
