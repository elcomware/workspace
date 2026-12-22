## What I did

- Marketing displays the built-in channels Email and Website as E-mail and Site web in French, including the campaign table, phone cards, filters, and editor options. English labels are unchanged.
- The underlying select/filter values, CSV and saved records remain Email and Website. Custom channel names and LinkedIn/WhatsApp are not translated.

## Checks

| Check                               | Command                                                                                   | Result                                                                                                                                                                                                          |
| ----------------------------------- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Marketing workflows and locale keys | Isolated PostgreSQL Pest: MarketingLocaleTest, CampaignResultsTest, MarketingWorkflowTest | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":86,"duration_ms":4034}`                                                                                                                     |
| Format and lint                     | `vp check Modules/Marketing/resources/js/Pages/marketing/index.tsx`                       | `pass: Found no warnings or lint errors in 1 file`                                                                                                                                                              |
| Test format                         | `pint --test tests/Feature/Workspace/Marketing/MarketingLocaleTest.php`                   | `{"tool":"pint","result":"passed"}`                                                                                                                                                                             |
| Exact Chromium build 91776          | Isolated authenticated staff in French and English                                        | `PASS French/English channel display, French Site web facet → Website CSV, Website selected value, E-mail selection posted Email, raw organic/LinkedIn/WhatsApp unchanged, responsive 390 without page errors.` |

## Screenshots

Reviewed French filter at 1440 px and saved French channel at 390 px: `workspace-resume-evidence/marketing-channel-verify/`. No layout was changed.

## Self-review against the guide

Scoped translation keys avoid changing the Email label used by other screens. The table keeps existing sorting, filter matching, export values and placement.

## Data

No migration, real publication or owner database use. The browser wrote one fictional campaign only in disposable PostgreSQL.

## Speed

No additional query, request or dependency.

## Questions and gaps

Other custom channel names are intentionally never translated automatically.
