# Native Learning and unified client portal implementation plan

> **For agentic workers:** implement task-by-task, test first, separate reviewed PRs and green exact-head CI. Do not introduce finished-looking but nonfunctional screens.

**Goal:** deliver the approved 21 staff/client screen concepts as a working bilingual native LMS integrated into the existing single account and client portal.
**Architecture:** Learning is a module with tenant-scoped canonical curriculum, versioned releases, distinct learning grants, evidence and documents. Portal owns the external account shell; Catalogue/Sales/Finance retain commercial authority; Media owns bytes; no cross-module imports. Course content locale is distinct from interface locale, assessment locale and immutable assessment attempts.
**Tech stack:** existing Laravel 13/PHP 8.4, PostgreSQL, Inertia/React, existing shared design system, no dependency/workflow or lockfile changes.
**Spec:** owner-approved 25 December 2026 design review pack (21 raster concepts); `learning-enrolment-roadmap.md` defines baseline risk and commercial boundaries, expanded here for native delivery. The owner approved the layouts and native LMS, not live deployment or payments.

## Global constraints

- Main staff sidebar has Learning / Formation immediately after Delivery, before Operations. One expanded section, peer links only; local record-level tabs use existing connected-tab styles. Client portal is one account, navigation conditional on actual project, purchasing, learning and document grants. Never mount staff controls in client portal.
- Keep existing project, order, download, generation, messaging, approval and billing flows intact; no duplicate authentication, accounts or menus. Use existing chiseled surfaces, cream tokens, compact button/control sizes, reusable panels, responsive layouts and short EN/FR translation keys. No duplicated language-specific structure or hard-coded two-language-only switches.
- Existing approved changes remain on main. Work on dot/ branches through draft PRs, check exact CI, merge only under the owner's standing review/merge authorization; synchronize local production review while preserving overlay. No direct main commit, no force push, no workflow/lock changes, no deployment, no provider secrets or actual charges/email. No write to docs/.
- All sample content synthetic; do not disclose actual learner data, publish live courses, invent rates or accreditation. Approval of UI is not approval of business values, privacy periods or commercial terms. Unknown/pending is never zero/complete, and no certificate before evidence.
- Only scratch databases. Additive migrations, tenant-composite FK and indexes. Stable explicit permissions, no implicit staff membership for external learners. Query budgets, pagination, bounded payloads, no sensitive page caching; expensive document jobs queued and idempotent.

## Review focus

- Foreign tenant node or grant IDs, cross-root parent, illegal depth, stale edit, duplicate/replay; reject without write.
- A source-language edit flags translations for review without changing past release, progress or open attempt; test that the exact language, version and rule of an assessment remain frozen.
- A course can be purchased independently or as a named programme allocation; buyer is not necessarily participant. Late settlement after hold expiry cannot overbook; verify before granting access.
- Expired/suspended/revoked course access must fail at every lesson/resource endpoint and preserve independently earned eligible documents, project access and other purchases; no arbitrary organisation document visibility.
- A submitted assessment is not necessarily passed; diagnostic, formative, summative and rubric evidence are distinct. Missing media or pending manual marking must not create achievement or cert. No fake integration or actual external network on tests.

## Implementation sequence and explicit gates

### L0 · Curriculum foundations (merged in PR #497)

- [x] Create `Modules/Learning` standard module metadata/provider, enable status; no dead routes until working controller. Model `CurriculumNode`, `CurriculumTranslation`, `CurriculumRelease`; additive migration, tenant-scoped root/parent references, composite unique identities, valid hierarchy, order, translation locale/state and immutable release. Bound drafts and snapshots to explicit size/depth limits. Standalone course or programme root, courses under programme, module under course, unit under module, lesson under unit; shared node identity across languages.
- [x] Before implementing, write `Modules/Learning/tests/Feature/CurriculumTest.php`: transactional create through authorized actions, valid root and children, reject foreign/illegal parent, source and locale variants share same node, stale writer rejection, published release unchanged when draft changes or locale added. No learning authorizations from HR roles. Read current enrolment roadmap for separate learner grants. First release capability need not expose learner-facing publication until offerings/permissions are built.
- [x] Build tenant-safe `Actions/SaveCurriculumNode.php`, `Actions/SaveCurriculumTranslation.php`, `Actions/PublishCurriculumRelease.php` (or split equivalent by responsibilities); exact revision checked; audit only identifiers/state not text. Authoritative state under DB transaction and locks. Short bounded localized title/summary/lesson content in safe structured data, never render unsanitized HTML. No inferred cross-language assessment equivalence.
- [x] Gate: focused Pest red/green, targeted Pint, full CI, SQLite and actual scratch PostgreSQL migration/FK tests, review. No UI claimed until real screens available.

### L1 · Staff curriculum catalogue and editor (screens 1, 3–5, 14)

L1a (merged #498) builds actual delegated author routes, learner-free overview, shared catalogue grid/list, collapsible curriculum tree, plain text draft/review, multi-language release selection and paired translation preview. L1b (merged #499) adds rich notes, Bloom outcomes, teaching plan and external resources. L2 extends authoring with real content blocks, teaching plans, media and richer catalogue data. Do not represent the initial author screen as the complete mockup or learner player.

- [ ] Extend working L0 routes/controllers and shared staff navigation only for real pages and allowed users. Overview metrics from actual data, server-paged catalogue list/grid, contextual details/tree, one stable selected node in URL, collapse & keyboard controls, compact connected tabs. Shared localized structure editor and source/target language dropdown(s), translation coverage/review states and explicit fallback, content block types as native data, learning objectives, teaching plan, resource reference, version/publish workflow.
- [ ] Test actual browser create programme, course/module/unit/lesson, edit EN and FR without duplicate nodes, locale change, draft/review/publish and denied users. Verify 1440/1180/390 in both languages, light/dark, no broken tab edge or unused space. Add routes/sidebar only as corresponding functionality lands.

### L2 · Native teaching content and media

- [x] Add bounded rich notes, learning outcomes, instructional models (flexible competency-based, test–teach–test), Bloom levels, practice activities, worksheets and safe resource manifests (private Media assets via contracts and approved external links; no server fetch of arbitrary links). Media titles, actual language, captions/transcript support; object storage adapter reused. Author view retains teacher plan separate from learner notes; shared resource refs and translations with rights.
- [ ] Render exact reviewed release in authorized player; enforce prerequisite structure, no content/answers leaked before gate, accessibility and low-bandwidth alternatives. Test unauthorized media/body, fallback labels, stale revision, no XSS in authored content, private resource retrieval.

### L3 · Offerings, cohorts and registrations (7, 15, 16)

- [ ] Explicit offering links to approved exact release/node and mode, language, dates, access rules, capacity and eligible policies. Free explicit approval; paid exact verified commerce lineage via neutral contract (do not substitute payment flag or fake download grant). Distinct named participant, purchaser and verified claim. Atomic capacity hold and idempotent expiry/confirm/release, waitlist and late settlement case. No external email or payment in automated tests.
- [ ] Cohort register, actual seat counts, dates/zone, instructor and attendance/session data, registration review, manage scoped access. PostgreSQL concurrent final-seat test, repeated claims, foreign tenant/user, expired hold, stale product/locale, module-disabled behavior, verified payment test double only at provider boundary.
- [ ] Independent grant and lifecycle scope; suspend/reinstate/extend/revoke with reason and authorized current policy. Expiration request-time, not queue-dependent. Record retained document rights.

### L4 · Unified account navigation, dashboard, learning path and player (2, 9–11, 19)

- [ ] Reuse `Modules/Portal/resources/js/Components/ClientShell.tsx` and existing app entry; neutral Learning read contract supplies bounded own grants/agenda to Portal. Cross-module contracts with null defaults. Dashboard compact left activity/right agenda; existing client functions kept. Learning submenu only as usable pages exist. Server-authorized course path, lessons & progress, notes, native practice, optional calendar source for sessions/deadlines. No duplicate route links or account identity.
- [ ] Real browser for one account independently holding project access + purchase + learning, learner-only and purchaser-only, guest claim, expiry, EN/FR and mobile, no staff route or foreign records. One progress record across locale switches.

### L5 · Assessment authoring, attempts, marking and feedback (6, 8, 12, 20)

- [ ] Learning-owned question bank and versioned assessments, diagnostic/formative/summative/competency, single/multiple choice, short and rich text, files, comparable rubric criteria and exact integer/rational weighting, optional timed conditions and attempts; release feedback explicitly. Freeze exact task wording, approved locale, rubric, grading policy/version on attempt; no mutable prior scores, correct answers concealed until policy release. Distinguish self-paced automatic scoring from human-reviewed evidence, learner may resubmit by policy.
- [ ] Actual browser author/attempt/submit/mark/release/resubmit and learner result; tests for idempotency, attempt lock/time, equal answer-set matching, unknown vs zero, grader authorization, foreign submissions, changed translations/version/no silent regrading, pending grade blocks completion. No external AI marking integration.

### L6 · Credentials, transcript, learner records and reports (13, 16–18, 21)

- [ ] Completion/evidence authority evaluates exact published rule; issue unique versioned certificate only when all required evidence passes, corrections or revocations audited without altering stable records. Document Studio/Media contracts for approved template and private queued output, branded mature documents with actual verified issue reference and limited verification disclosure. Transcript/grade reports reflect released evidence, preserve missing/pending state; no invented credit or accreditation. Client combined document registry lists only owned permitted records with private delivery.
- [ ] Staff register/reporting with bounded server pagination and actual aggregate denominators. No raw individual results to corporate purchaser without explicit authority. Test certificate issuance concurrency, failed job/retry, revocation, course expiry, retained cert/receipt, unrelated client and learner data denial, actual rendered printable document, EN/FR.

### L7 · Operational lifecycle, verification and handoff

- [ ] Configurable privacy/retention and legal-hold behavior (no invented retention periods). Archive content independently, conservative retention of required records; operational audit/log redaction, recorded failures, backups/restores; no real provider or deployment. External LMS and media providers remain replaceable contracts, not required for native launch.
- [ ] Full actual synthetic workflow: create bilingual programme and lesson, publish reviewed version, enrol verified adult purchaser and distinct participant, ordinary paid synthetic provider confirmation or free explicitly approved registration, finish lessons, assessment and trainer mark, valid certificate/transcript, expiry and separate active project/order unaffected. Concurrent controls and cross-account access. Full suite, exact main CI, actual EN/FR desktop/mobile light/dark screenshots, PostgreSQL upgrade and restore, N+1 checks with growing data. Sync review branch only after main green. Report all real blockers and exact tests; no production-ready claim solely from CI.

Each stage owns a small set of draft PRs if required; update this checklist from verified outputs and keep plans/reports on branches, avoiding scope creep. If a stage requires a new high-risk business policy, leave activation disabled and record the gap rather than inventing values.
