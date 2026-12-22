## What I did

- Localized the Marketing schedule headings and help, Journal article states and dates, campaign planner controls, and row/bulk actions in English and French.
- Campaign state labels are short and contextual: Planifiée, Prête and Terminée. Display and facet labels are translated; canonical values still drive sorting, matching, CSV, action payloads and badge tone. Authored campaign names, channel names and article titles are unchanged.
- Localized Marketing-owned server feedback, including success/failure text and singular/plural bulk planning feedback. The contact form, campaign link behaviour, real counts, sidebar and routes are unchanged.

## Checks

| Check                        | Command                                                                          | Real final output line                                                                                                                                                                                                                                                                                                                     |
| ---------------------------- | -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Scoped frontend style        | `vp check Modules/Marketing/resources/js/Pages/marketing/index.tsx`              | `pass: Found no warnings or lint errors in 1 file`                                                                                                                                                                                                                                                                                         |
| PHP test style               | `pint --test tests/Feature/Workspace/Marketing/MarketingLocaleTest.php`          | `{"tool":"pint","result":"passed"}`                                                                                                                                                                                                                                                                                                        |
| Key inventory                | Node scan of literal t() calls against both dictionaries plus proposed exact map | `Missing not mapped []`; `New mapped 25 of 25`                                                                                                                                                                                                                                                                                             |
| Scoped PHP analysis          | `phpstan analyse` on MarketingController and CreateCampaign                      | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                                                                                                                                          |
| Diff check                   | `git diff --check`                                                               | No output, exit 0.                                                                                                                                                                                                                                                                                                                         |
| Scoped locale/campaign tests | Isolated PostgreSQL Pest                                                         | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":82,"duration_ms":2575}`                                                                                                                                                                                                                                                |
| Browser                      | Isolated French/English Marketing walkthrough                                    | `PASS: actual French headings, dates and Journal/planner labels; translated status facet kept canonical Ready CSV, canonical complete POST, translated server toast and English chip; raw titles and LinkedIn preserved; desktop date nowrap, centered editor at 1440/390, and French single-line status without overflow or page errors.` |

Whole-repository checks are recorded at integration, not claimed here.

## Screenshots

Reviewed actual French schedule at 1440, 1180 and 390 px and French edit dialog at 1440 and 390 px in `workspace-resume-evidence/marketing-ui-locale-verify/`. The final exact browser run verified editor centering and desktop date layout without broadening page overflow. The native date input retains the browser format; French schedule dates use the app formatter.

## Self-review against the guide

This is a language pass, not a redesign. The existing compact summary, card structure, theme and help affordances are retained. The change centers only the Marketing planner and keeps formatted desktop schedule dates together; it leaves the native date field as-is. Named campaign/channel/article values are authored data, not interface copy.

## Data

No migrations, new records in the owner's environment or changes to canonical data. Browser verification uses a disposable local database and a fictional Marketing campaign.

## Speed

No new dependency, network request, query or index. Translation is client display-only.

## Questions and gaps

Framework validation, other modules and authored campaign/channel/article content are not translated by this change. The public site, counts and existing links are unchanged.
