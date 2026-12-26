# L9g — Learner-centred records and course access

## Scope

The staff learner records view is now a grouped learner register with a selected-person inspector, rather than a separate row and destination for each enrolment. Only the selected course's restricted data and actions are presented.

## Implementation

- Shared tenant-scoped enrolment facts, group by learner with honest mixed access state, exact counts, literal learner/course search, status filter and bounded server pagination. Keep the existing enrolment JSON contract for its consumers; the Inertia workbench and explicit learner JSON view use grouped people.
- The selected person must be in the current authorized roster; the selected grant must be on that person's current page. Four attached tabs load enrolments, released results, completion documents and actual access history, with independent result/history paging. No unreleased marks, certificate storage keys or other learners' records.
- Use the existing authorized course suspension/resumption action with required reason. Expired access cannot be resumed by this action, self-management is prohibited, and other courses are not modified. No invented historical event or notification claim.
- The compact header uses six small colour-coded metrics, shared chiseled panel, precise scope dates/status and progress, responsive roster and inspector. Shared attached tabs, reason dialog and thin focus behavior; English/French translations.

## Verification

Red selected learner projection absent; now the actual assessment/completion lifecycle test passes 567 assertions including selected learner/foreign grant denial, actual corrected released result, credential metadata, and fixed query count after 30 additional learners. Full fresh PostgreSQL 62 tests, 3,439 assertions, zero missing foreign-key indexes. Full SQLite 1,029 passed, 23,701 assertions, 138 skipped. PHPStan, Vite+ format/lint, module isolation, TypeScript and SSR passed.

Actual seeded PostgreSQL browser: three distinct synthetic learners, ten course grants, six in progress and four completions. Selected a real active grant, opened the reason modal, suspended it, verified its persisted state and reason, resumed it, then opened Results, Documents and History. Verified English/French desktop and dark phone (390px), one shell, no overflow/page errors. The first visual comparison revealed oversized metric cards; removed the old four-card grid override and re-rendered the final six-card compact row, with functional browser acceptance rerun. Private screenshots are not committed.

## Remaining

Full raster acceptance still requires remaining screens and integrated branch synchronization. No live provider, production data or deployment.
