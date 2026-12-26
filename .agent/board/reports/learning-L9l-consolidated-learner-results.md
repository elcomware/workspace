# L9l — Consolidated learner results

The raster comparison exposed a real navigation and presentation gap: an individual completion record did not replace a consolidated learner Results workspace.

## Implementation

- Add the single client's Results destination in the existing Learning sidebar and a direct link from My learning. Select a real owned course from a searchable, server-paged bounded directory. No duplicated learner account or staff shell.
- Show exact released/corrected assessments using the existing transcript authority. Pending or unattempted evidence never becomes a score. Show actual released/passed counts and latest released mark, not invented aggregate competencies.
- Connected Results, Certificates and Transcript tabs. Present the selected learner's actual recorded completion requirements, certificate artifact preview, validity state, download, verification and true printable transcript links. Historical own records remain available without silently restoring course access; another learner's grant returns 404.
- Use existing credential and transcript scopes; do not return draft answers, raw storage keys, hidden rubric marks or other users' records. Read only the selected grant's evidence in bounded queries. Optional module defaults deny rather than substitute data.

## Verification

Actual lifecycle route red 404; final test 1/625 assertions, including corrected latest score, pending result redaction, selected certificate tab, no match, other learner denial and constant selected gradebook query count after 30 additional learners. Full fresh PostgreSQL 64 tests, 3,598 assertions, zero missing foreign-key indexes. Full SQLite 1,029 passed, 23,766 assertions, 140 skipped. PHPStan, types/SSR, format/lint, module isolation and token gate passed.

Actual browser: selected a real own course, verified grades, actual private certificate PDF header, printable transcript, connected tabs and recorded evidence. English/French desktop and dark phone, one shell, no overflow or page errors. Then reran 56 updated client/translation/calendar screen checks with the new Results sidebar and selected real transcript preview in the unified Documents register; all passed. Combined with prior 96/96 strict matrix and 8/8 dashboard/staff-video rerun, the 21 reference areas have local browser evidence. Private screenshots and 21 full native-size side-by-side comparisons remain outside GitHub.

## Deliberate differences / still external

Real data varies from illustrative amounts and learner/course names; no fake score, competency attainment, applicant identity, project cover or provider is synthesized. Course/assessment content is the actual selected state; released feedback does not invent a return-for-revision state. Real paid provider-browser onboarding, SMTP delivery, ARM staging, approved privacy/retention periods and final GitHub synchronization remain separate. This is local engineering and visual verification, not a live production launch claim.
