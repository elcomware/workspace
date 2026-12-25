# L2b — Required and optional lessons, real prerequisite gating

## Result

Exact reviewed source-language lesson settings now freeze a single access rule per lesson in the curriculum release. Earlier required lessons in the same course may be selected as completion prerequisites; self, foreign, forward, optional and cyclic dependencies fail publication, and a course containing lessons must retain at least one required lesson. Other languages can review and display the shared policy but cannot override it. Legacy snapshots without access metadata retain the original required/no-prerequisite behavior.

Author inspector offers real required or optional selection and contextual eligible prerequisites. Learner outline shows locked/optional states, keyboard-accessible disabled tree items, and sequential navigation refuses a locked next lesson. Direct page and completion, assessment read/start, personal-note, download, playback and captions endpoints are scoped to the active grant and frozen prerequisite completion. Completion is append-only within the frozen release, and the existing asset stream rechecks the current grant. Optional lessons and their assessments do not count toward mandatory completion evidence; explicit offering completion policy continues to control credentials.

This implements completion prerequisites, not a separately configured minimum assessment-score unlock. The latter requires pinning the exact assessment version before an offering opens and a distinct reviewed rule; no fictional control is shown.

## Verification

- Red test initially failed on unsupported lesson settings. Fresh focused gate tests now cover source/target separation, same-course earlier order, wrong/optional/self/forward constraints, locked body/notes/completion/assessment, genuine unlocking, optional completion calculation and immutable earlier release. Actual native video/audio/caption/download tests deny locked access before underlying media becomes authorized.
- SQLite full: 1,028 passed, 23,467 assertions, 126 skipped. Fresh PostgreSQL: 42 passed, 2,028 assertions, zero missing FK indexes. PHPStan/Pint, TypeScript, formatting/lint, build SSR, catalogue consistency and module isolation passed.
- Actual synthetic browser source editor selected prerequisite, set optional lesson, saved and reviewed both languages (translated policy read-only), then published the frozen release. Separate isolated synthetic enrolment: twelve EN/FR light/dark 1440/1180/390 screenshots, disabled locked item, direct French locked request 404, sequential Next disabled until completion, second lesson unlocked and certificate requirements met without optional lesson; no overflow or page errors. No external learner data or deployment.
- Private screenshots learning-L2b-access. Actual policy and visual deviations from reference documented; not an entire LMS release claim.
