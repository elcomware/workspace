# L5c1 — Assessment author workbench

## Result

Reference 06: replace the long all-question form with a compact, connected assessment workspace. Actual grouped question outline/search and selected question, real section and question weights, automatic choice or manual rubric editing, reusable published question bank and assessment policy inspector. Shared attached tabs for settings, rubric, preview and translations; locale selector supports the release languages. Published controls remain read-only. Preview is the current author draft, not an interactive learner attempt. The native curriculum and evaluation backend is unchanged.

Deliberate deviations: this assessment model uses exact percentage weights, not invented points. Prompts remain plain text, and rich learner responses use the actual learner editor. No fake competency link, Bloom classification, source-excerpt embed or per-question feedback is advertised. Assessments may be selected through the real register, and a draft is bound to an existing curriculum release. Reference 06 remains partial rather than pixel-complete.

## Evidence

- Full local suite passed: 1,026 tests, 23,388 assertions, 126 skipped. TS, formatting/lint, SSR build, module isolation and design-token scan passed. No workflow or lockfile change.
- Actual fresh local browser journey: created a bilingual summative assessment with choice/rich-text question, balanced 50/50 weights, two attempts, 30-minute limit and 70% pass; reviewed rubric and preview, saved/published, searched and selected a read-only question. Cohort approval through current participant row action; learner drafted and reloaded answers, submitted, staff marked 80% criterion, released actual 90% grade, learner saw it in English and French dark/mobile. Old browser selectors needed adaptation to the existing cohort and learner screens, not license to change them.
- Separate real browser reused published question in another draft, retained bilingual answer key and persisted on reload, opened bank at 390px. Twelve additional English/French light/dark views at 1440/1180/390, no page errors or horizontal overflow. Actual comparison privately reviewed; no private mockups pushed.
- Private screenshot directory learning-L5c1-workbench. No live deployment, real learner records, or charges.
