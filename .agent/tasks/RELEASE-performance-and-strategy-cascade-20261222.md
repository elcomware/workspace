# Performance, contributions and strategy cascade — implementation plan

> For agentic workers: execute bounded slices test-first through the approved release workflow, with independent review and exact hosted CI before merging. Keep this separate from existing M0–M6 evidence; it expands M1/M2/M4 acceptance, not a substitute for unfinished T01–T15 work.

**Goal:** Connect every role's measurable contribution to the company strategy, while supporting equitable, configurable team and individual evaluations, explicit human decisions and traceable strategic progress.

**Architecture:** Build on existing Strategy objectives, parent links, annual plans, indicators, measurements and the Performance annual-review state machine. Use stable organization-scoped references to Access units/teams and People staff/manager relationships across module contracts, not duplicated HR records. Version assessment definitions, snapshot assignments and evidence, and separate measured strategic results, individual evaluation grades, and optional development/potential assessment.

**Tech stack:** Existing Laravel 13 modular architecture, PostgreSQL, React/Inertia, shared design system, translation catalogue EN/FR, installed Tiptap editor (no new dependency or lock-file change).

**Owner approved direction (22 Dec):** cycles for an individual, team, unit/department or company; automatic proposed manager/lead/head adjustable; flexible scored and non-scored questions and rich-text responses; weighted questions, sections and reviewers; People, Process, Purpose contribution views; objective definition, assignment, measurement, employee contribution and manager validation; strategy can see whether department and company goals are met based on genuine evidence. 9-box developmental view can separate results and growth potential. No automatic pay, promotion, dismissal or other consequential decision from a calculated classification.

## Design and boundaries

Two complementary workflows:

1. **Strategy cascade and goal management:** strategic plan → annual unit objective → team objective/contribution → employee goal/contribution. An objective can be linked to one canonical result or a documented supporting relationship. Team and individual contributors may propose goals, targets and check-ins; manager/lead validates or returns evidence and reason. Cross-team collaboration is visible without duplicate numerical credit. Department and strategic dashboards show People/Process/Purpose, planned vs actual, target direction, status, overdue, pending validation, missing data and drill-down to the responsible team/approved evidence (not private HR feedback).
2. **Evaluation cycle:** launch individual evaluations for selected staff or a whole group in one batch, AND a separate collective evaluation for the team/unit where appropriate. Templates have performance and optional growth/development rubrics; sections/questions can be tagged by contribution pillar. Aggregate performance scores and independently calibrated growth evidence can place eligible people on a configurable 3×3 development matrix; collective team grades are not plotted as individual potential.

Alternative considered: add a questionnaire to today's annual review alone. It would leave the strategy disconnected and force users to recreate objectives manually. A generic new survey subsystem would duplicate the existing reviewers and evidence and lose historical continuity. Prefer extending the existing modules through stable contracts and incremental versioned capabilities.

### Product experience

- **Direction → Strategic plan:** strategic and annual objectives, linked unit/team contributions, progress bars based on validated actual measurements, unassigned targets and drill-down by pillar/unit.
- **My work / People → My objectives:** assigned and proposed goals, target/baseline/period/direction/unit, check-in with evidence, status Draft → Submitted → Validated or Returned; validated entries are immutable revisions.
- **People → Performance:** template library, review cycle list, scoped launch with roster preview and explicit missing-manager resolution; each review has sections, question types, evidence, marks and moderation. Overview remains compact, no repeated sidebar controls; 3 clicks to the key view.
- **People → Development matrix:** authorized calibrated 9-box view, evidence/axes and review time, no placement if incomplete, restricted individual drill-down and accessible table equivalent; separate from strategic performance reports and actual finance fields.

### Calculation contract

- Author records baseline, target, unit, period, direction, measurement method, evidence requirements, ownership and validation. Use existing exact fixed decimal precision; no implicit integer/float rounding of saved targets. Metric-specific formula and authorized aggregation method: sum only additive non-overlapping units, ratio using total numerator/denominator, weighted mean only when explicitly configured and units compatible, or named roll-up for milestones. Missing and pending data are unknown, not zero. Do not add multiple employees' appraisal grades to create strategic KPI actuals. A team check-in can validate one result; individual contributors linked to that result show evidence/coverage but do not count the same result again. No arbitrary strategic statuses when no denominator or baseline. Flag missing/late/needs validation separately from achieved/missed based on configured target direction and period.
- Collective reviews have a typed subject (team, unit/department, company) and their own scoped subject/cycle uniqueness and tenant-safe references; do not create dummy employees or relax the existing employee appraisal uniqueness. Launch is atomic/idempotent with concurrent duplicate tests.
- A template has independently configured section weights (100% across scored sections per axis) and question weights (100% within each scored section); qualitative questions may remain unscored. Each reviewer contribution has explicitly configured weights totaling 100% per axis. Numeric or rubric-scored choice answers use fixed score mapping; multiple-answer scoring rule explicit, never infer correctness. Short answer or rich-text narrative can be scored only by the recorded reviewer using an explicit rubric; no automated AI scores. Optional N/A requires reason and configured treatment, not an implicit zero or inflated grade. Incomplete required scores block moderation/release. Preserve raw scores and deterministic normalized decimals; display rounding only.
- Reviewer roster uses effective dated active team membership, current position/unit and People manager. Unit and team leads are resolved from membership to active staff. Never silently fall back to the first colleague, assign self as manager, duplicate reviewer or grant cross-tenant access. Preview suggested assignments, conflicts and omissions; People manager confirms or overrides with recorded reason. Freeze roster at launch; explicit reassignment is versioned/audited. Do not fabricate historical manager or lead relationships: resolve available effective contract/position and dated memberships, mark unresolved historical manager/lead assignments for explicit confirmation, and snapshot the confirmed roster as of launch. Employee can acknowledge or flag a factual correction. Human calibration documents rationale and overrides; preserve prior results and definitions.
- Nine-box: X=calibrated performance result; Y=separate rubric/evidence-based growth/development potential. Explicit configurable low/medium/high thresholds for each, effective by cycle/template version; no universal binding default threshold or employment decision. Missing axis or insufficient evidence stays unclassified. Option for no matrix. Role-specific evidence, consistent criteria and contextual support; do not draw in sensitive identity attributes or infer personal traits.
- Rich text: established Tiptap editor for long answers with paragraphs, headings where appropriate, ordered/bullet lists, bold/italic/underline, and safe links. Server verifies structured content schema and rejects unsafe URL protocols and unsupported embedded code; no arbitrary HTML. Long responses generously configurable within a tested transport/storage limit, not a literal unlimited payload; attachments use governed private Media permissions. EN/FR generated interfaces, template labels can carry authored bilingual values, no translated stored answers.

### Authority and privacy matrix

- Employee: read assigned/own objectives and submit own check-ins/answers, never validate or approve own evidence. View own released results only, not peer/manager private drafts.
- Assigned manager/lead/head: view scoped assigned objectives/team aggregate and submitted evidence only where authorized, validate/return contribution, complete assigned assessment, no access for unrelated unit or suspended/terminated membership. Reassignment is explicit and logged.
- Peer: only their review assignments and explicitly shared evidence, no other reviewers' private response or scores beyond recorded policy.
- People performance managers: publish templates, preview/confirm roster and overrides, moderate/release, authorize correction; role and tenant checked on every mutation and evidence download, not only navigation. Access manager oversight remains explicitly scoped.
- Strategy/Direction: read authorized strategic aggregate and approved measurements/check-in evidence according to unit/organisation scope; not private individual appraisal or potential data. Finance never derives payroll or tax from an evaluation grade/box.
- Every query/download/mutation performs current authorization even when the roster or result retains historical assignment snapshots. Former reviewers lose current access without retroactively editing historical records. Verify direct URL, cross-tenant, inactive and revoked access, aggregate redaction and missing-data cases.

## Milestones and acceptance tests

### P1 — Safe scope/roster proposals and explicit individual manager

Files: existing Performance Setup and OpenAnnualReview/AnnualReviewController; new Performance roster read service and explicit cross-module People/Access contracts for effective active membership/lead resolution. Add isolated tests in `Modules/Performance/tests/Feature/ReviewRosterTest.php`.

- [ ] Red: missing manager cannot silently choose a peer; team/department launch preview includes only active eligible staff as of chosen date; manager/lead membership to staff mapping is correct and no cross-tenant/duplicate/self reviewer is suggested.
- [ ] Implement scoped roster preview for individual, team, unit (explicit include descendants), organisation; human choose manager/peer when missing or conflicting; override reason and auditable proposal before launch; existing individual cycle remains compatible.
- [ ] Actual EN/FR mobile/desktop preview for employee, manager, group and missing manager, with authorization denial and 25/500 staff query growth measurement; independently reviewed exact green PR.

### P2 — Versioned evaluation templates and builder

Files: new Performance module migrations/models for template, immutable template version, section and question definitions/options/rubrics; validation and launch snapshot services; template builder page using shared Controls, existing editor; tests `ReviewTemplateTest.php`.

- [ ] Red: reject negative weights, non-100% axes/sections, duplicate choices, invalid option scores, unknown question type, unsafe rich text links; published template edits create a new version, previous cycle remains exact.
- [ ] Implement draft/template publish/version, question type enum (single choice, multiple choice, numeric/rating, short text, rich text), scoring mode/manual rubric or explicit choices and qualitative item; two optional axes and pillar tags. Use existing rich text editor and private evidence attachment.
- [ ] Verify roundtrip authoring, responsive bilingual labels, keyboard and rich text marks/links/list persistence. Test malicious inputs, role access, preview of both axes, version immutability.

### P3 — Strategic contribution assignment and manager validation

Files: Strategy objective/indicator contracts; new Strategy assignments/contribution/validation records, corresponding Performance goal links and user objectives/check-in actions/controllers; tests `StrategicContributionTest.php`.

- [ ] Red: employee submits own proposed target/evidence but cannot validate own; authorized manager accepts or returns; assigned goal scope/period and metric target/unit align; team lead/head can validate authorized team contributions; unrelated or cross-tenant goals/revisions denied.
- [ ] Implement draft/submit/validate/return/versioned revisions and team/individual links, preserve existing Strategic Plan/AnnualPlan/Objective/Indicator rows and EmployeeGoal links. Store reviewer/time/source, source definition version and prior result history. No silent KPI actual update from unvalidated individual marks.
- [ ] Actual browser journey: company process target → operations unit → cleaning team → individual checklist contribution → manager validation, view history; repeat People/Purpose example. Verify denied/reassigned/terminated member and scope dates.

### P4 — Validated strategic measurement and roll-up

Files: Strategy read model and aggregation policy, strategic overview detail and unit/team drill-down using existing design, contracts with contribution query; tests `StrategicContributionRollupTest.php`.

- [ ] Red: same team result linked by two employees counts exactly once; incompatible units or missing denominators remain unknown; actual direction and threshold correct for increase/decrease and milestone; pending/returned evidence never changes validated result.
- [ ] Implement explicit aggregation rule per indicator with distinct result keys, reviewed measurement source, accuracy, coverage, missing/overdue/awaiting validation and target achieved/missed. Preserve period/effective history, unassigned target visibility. Show strategic summary and filtered drill-down with no disclosure of private HR evaluation narrative. Explicitly choose one canonical result per indicator/period/source using the existing approved measurement stream, including manual Indicator Measurements or KeyResultCheckins; validated contribution projections are attribution/coverage unless the indicator's configured authoritative source is the contribution roll-up. Never count a manual measurement and its supporting contributions twice; concurrent submit/validate/revise uses database uniqueness, idempotent transaction and audit.
- [ ] Actual seeded multi-unit strategy dashboard check, People/Process/Purpose status and precise drill-down. Compare sum/ratio/missing/no-duplicate scenarios, query growth, secure tenant scope and actual screenshots.

### P5 — Scoped cycle launch and questionnaire completion

Files: Performance launch action, review snapshot/answer tables, existing reviewers/phase controller and form components; tests `ReviewCycleScopeTest.php`, `ReviewQuestionnaireFlowTest.php`.

- [ ] Red: atomic batch roster detects duplicate review for subject and cycle, missing assignments/invalid template, same-team collective evaluation separate from individual. Required answer validation, type-specific selections, rich-text sanitization, reviewer permissions and closed step immutability.
- [ ] Implement group batch launch, collective team/unit/department/company evaluation, explicit reviewer assignment, typed answers against immutable versions, existing evidence/step transitions and auditable reassignment. Do not remove existing annual review route or history.
- [ ] Actual synthetic cycle for two individuals plus separate collective team and company evaluations; self/peer/manager completion with all types, unauthorized and late submission tests, keyboard/mobile/french/dark, no unrequested external emails.

### P6 — Weighted results, grade, moderation and growth evidence

Files: Performance scoring service with exact arithmetic, moderation/result and history projection, rubric and grades UI; tests `WeightedReviewScoringTest.php`, `ReviewModerationTest.php`.

- [ ] Red: nested weights yield deterministic exact expected normalized scores; no score on qualitative answers; required missing evidence blocks release; explicit approved N/A handling reproducible; changed template doesn't alter old results; conflicting reviewer scores visible for calibration.
- [ ] Implement result calculation per reviewer/section/question; distinct performance and growth axes, configurable grade bands/thresholds captured per version, transparent breakdown and human moderation/override reason. Release/development plan/employee acknowledgement, historical revision and audit.
- [ ] Actual full synthetic review from launch through acknowledgement, manual rubrics and grade reconciliation, denied and stale version tests; no automated financial/employment side effect.

### P7 — Optional 9-box development view and strategic integration acceptance

Files: Performance talent calibration/read model, protected development matrix and accessible table, existing Direction strategic overview goal/coverage link, tests `TalentMatrixTest.php`, `PerformanceStrategyJourneyTest.php`.

- [ ] Red: missing growth/performance axis or unapproved score leaves unclassified; explicit configured thresholds classify low/medium/high reproducibly; team result never used as individual potential; employee, reviewer, manager and HR role privacy enforced; no auto-generated pay/promotion/dismissal.
- [ ] Implement optional human-reviewed nine-box, development notes and historical snapshots, no exposure outside authorized scope, separate from strategic progress. Report matrix count and unknowns by authorized group, no forced ranking. Strategic overview remains evidence/metric-driven.
- [ ] Full cross-role browser walkthrough covering all levels and two languages/themes/widths, verified audit history, threshold version preservation, actual test database and privacy denial. Measure realistic PG/Redis query/latency and pagination, record all M6 gaps. Independent exact CI and review before merging.

## Global delivery requirements

- Keep existing approved M0–M6 release plan alive. This extension gets its own scoped PRs, explicit evidence and dependencies; any remaining owner rules, rating rubrics, model values and hosting approvals remain open, not guessed.
- Follow repository AGENTS and board. No direct main, force push, workflow/lock-file changes, production data, unrequested real email, protected invoice/payment changes, or bypass. Use only isolated synthetic tests and source-build compatible code.
- Tests/template versioning must protect old reviewed goals and results. No destructive migration or new dependencies. Each slice begins with failing regression, checks SQLite and actual PG where applicable, full CI run and independent exact candidate review. User sees actual screenshots, not mockup-only claims.
- Use existing design tokens/help tips, compact cards, explicit loading/error/empty/denied states, keyboard affordances, and no duplicate nav; maintain performance budgets and async where heavy.
- Final criteria: all P1–P7 plus old task gates independently tracked; actual staging native/container and owner-approved deployment are separate final release gates.
