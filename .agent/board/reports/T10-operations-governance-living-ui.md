## What I did

Refreshed the two actual overview views without changing permissions or workflows. Process Health shows four approval states in a compact two-by-two grid beside the top-aligned pending queue on desktop, with the queue beneath the grid on phones and one Procurement link. Controls & Evidence summarizes the three evidence sources, keeps event dates and source links, and moves explanatory copy into keyboard-accessible help. No evidence count is described as compliance.

- Modules/Operations/resources/js/Pages/operations/process-health.tsx and resources/css/process-health.css: semantic status glyphs only for nonzero states, bounded desktop split, and non-clickable empty state.
- Modules/Access/resources/js/Pages/access/controls.tsx and resources/css/controls-evidence.css: real source-state counts, compact receipts, correct Governance workspace palette, and accessible summary/tooltip structure.
- lang/fr.json: three short added translations.

## Checks

| Check                | Command                                                     | Real final output line                                                         |
| -------------------- | ----------------------------------------------------------- | ------------------------------------------------------------------------------ |
| Whole frontend       | npm run check                                               | All 729 files are correctly formatted; no warnings or lint errors in 404 files |
| Types                | npm run types:check                                         | Exit 0                                                                         |
| Client and SSR       | npm run build:ssr                                           | Exit 0                                                                         |
| Existing access/data | ProcessHealthTest and ControlsEvidenceTest, isolated SQLite | 6 passed, 122 assertions                                                       |
| Real browser         | Chromium EN 1440 light and FR 390 dark, before and after    | errors:[] in all four runs                                                     |
| Roles                | Same synthetic SQLite fixture, ordinary member              | memberStatus:403 on both pages                                                 |
| Whitespace           | git diff --check                                            | Exit 0                                                                         |

Actual browser verified Operations 1/1/1/0 and pending reference in the populated fixture, empty FR queue, the existing procurement link, Governance 1/2/0 and 0/3/0, both original scoped source links, and keyboard help open/Escape close. Browser geometry asserts both desktop panels start on the same row, the metric region does not exceed 28rem, and the queue stacks on phones. No viewport overflow was observed at checked sizes.

## Screenshots

workspace-resume-evidence/t10-living-ops-governance/index.html: eight before/after captures of Operations and Governance, EN desktop and FR dark phone.

## Self-review against the guide

Used the existing cream and dark surfaces, small semantic icons, quiet rules and unchanged shell. Zero-state glyphs stay quiet and every state has a text label. No colored edge bars, invented data, new buttons without a workflow or duplicate source links. Other Operations/Governance pages were not changed.

## Data

No migrations or seeders changed. Synthetic SQLite only; nothing run on elcomware or elcomware_freshcheck.

## Speed

No new reads, writes, indexes, caches or background jobs. Highlights summarize existing typed props.

## Questions and gaps

Only EN1440 light and FR390 dark were visually run. Hosted CI and reviewer sign-off remain the integration owner's gate. The Review Calendar and Procurement register retain their earlier UI.
