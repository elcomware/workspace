## What I did

- The Marketing schedule shows actual tenant-scoped enquiries and opportunities per campaign, using the existing Sales aggregate through its contract. Real zero is displayed as zero; when the provider is unavailable the table shows a clear notice, dashes and blank CSV values, not zero.
- Both numeric columns are sortable and use the active locale. Phone records retain their status, both counts, and compact channel/date context.
- Did not add visits, conversion percentages, revenue, forecast or a misleading Sales link. Sales does not expose a campaign-identity filter.

## Checks

| Check                                     | Command                                                                                                      | Real final output line                                                                                                                                                                                                                                              |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Marketing result and workflow regressions | Isolated PostgreSQL `pest tests/Feature/Workspace/Marketing/{CampaignResultsTest,MarketingWorkflowTest}.php` | `{"tool":"pest","result":"passed","tests":4,"passed":4,"assertions":70,"duration_ms":3324}`                                                                                                                                                                         |
| Scoped static analysis                    | `phpstan analyse --no-progress --memory-limit=2G` for the four backend files                                 | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                                                                   |
| Scoped formatting                         | `pint --test` on contract, providers, read model and test                                                    | `{"tool":"pint","result":"passed"}`                                                                                                                                                                                                                                 |
| Client style                              | `vp check` on Marketing index and CSS                                                                        | `pass: Found no warnings or lint errors in 1 file`                                                                                                                                                                                                                  |
| CSS tokens                                | `python3 scripts/agent/tokenize.py Modules/Marketing/resources/css/marketing.css`                            | `TOTAL {} dry run`                                                                                                                                                                                                                                                  |
| Diff                                      | `git diff --check`                                                                                           | No output, exit 0.                                                                                                                                                                                                                                                  |
| Browser                                   | Isolated campaign-results Chromium walkthrough                                                               | `PASS: French campaign table 0/0 → 1/0 via anonymous campaign brief → 1/1 via authenticated conversion, unrelated zero stayed numeric, 390px cards show both counters and existing channel/target, missing provider displays dashes with a notice, no page errors.` |

Whole-repository checks belong to the integration branch; this report records the scoped evidence only.

## Screenshots

Reviewed French desktop (1440 px), phone (390 px), and unavailable provider phone (390 px) in `workspace-resume-evidence/campaign-results-verify/`. On the exact final Chromium bundle, the phone subtitle was hidden in desktop table rows and status badges stayed on one line. The unavailable-provider notice also has a separate phone screenshot. No separate dark-mode or 1180 px proof was run for this slice.

## Self-review against the guide

The existing schedule, row actions, four summary tiles, Journal and navigation stay in place. Existing surrounding Marketing labels and old campaign cards are not being redesigned in this change.

## Data

No migrations, customer data or owner database changes. Regression and browser scenarios use fictional tenants and records in disposable PostgreSQL. Existing unique tenant/enquiry opportunity constraint underpins the aggregate.

## Speed

No new query or index for the available-provider path. Results reuse the existing grouped aggregate and do not fetch per campaign; when the provider is unavailable, neither Sales count query runs.

## Questions and gaps

Marketing can show counts, but a campaign-filtered Sales drill-down needs a distinct tenant-scoped Sales filter and is not offered here. No claims about visits, wins or revenue.
