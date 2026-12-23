# M0 · Release scope and evidence ledger

Baseline `801cfc89903b3d256c68632b36f20a6731054473` (22 Dec 2026). This is an inventory of criteria and existing evidence, not a fresh acceptance or test run. Source is the [task list](../../tasks/README.md), detailed briefs, [review board](../to-builder.md), [evening verification](PRODUCTION-readiness-verification-20261222-evening.md), and the test files listed below. The existing board status is stale in several places; use evidence rather than silently changing accepted status. For T04–T09, T10, T11 and T12 the original scope has no detailed task file; their roadmap description and actual slice reports provide the acceptance boundaries, not an invented substitute brief.

**Status vocabulary:** E = existing implementation evidence (at least a named report or test, not newly executed); P = partial, new acceptance verification or implementation needed; O = open engineering work; B = owner/accountant/host approval or authorized external evidence needed. E does not mean every interaction or entire task is complete. All gates also require exact candidate independent review and checks.

## Business workflows (M1)

### T01 pack module, model schema, pack hierarchy, dated accounts, regional placeholders

- **Status:** E
- **Existing evidence:** [T01](T01.md); `JurisdictionPacksTest.php`, `JurisdictionReviewTest.php`
- **Remaining acceptance:** Recheck seed idempotence, no unsupported values invented, original 121-account reference integrity.

### T01 contracts, legal entities, primary entity, currency, tenant permissions, backfill

- **Status:** E
- **Existing evidence:** `LegalEntitiesTest.php`, `JurisdictionScreenTest.php`, `AccessIsolationTest.php`
- **Remaining acceptance:** Actual role/negative paths; rehearse target data migration without changing historical records.

### T01 screens, compact account classes and reference rules, verified status

- **Status:** E/P
- **Existing evidence:** reviewer accepted seven fixes 21 Dec; [T01](T01.md); `JurisdictionScreenTest.php`
- **Remaining acceptance:** EN/FR desktop and phone, authority/source labels; real jurisdiction policy and formal verification B.

### T01 company reporting and accounting calendars, history, number/report/payroll effective dates

- **Status:** E/P
- **Existing evidence:** [accounting-year history](workspace-accounting-year-history.md), [calendar stages](workspace-central-calendars-stage-a.md), `OrganizationCalendarsTest.php`, `EntityAccountingCalendarTest.php`, `EntityAccountingHistoryTest.php`, `AuthoritativeAccountingYearsTest.php`, `FiscalReferenceCalendarTest.php`, `CompanyReportingQuotedWorkTest.php`
- **Remaining acceptance:** Historical boundaries, real settings and transition opening/closing policies B.

### T02 number config, token parsing, sequence/resets, tenant/entity/scope isolation, transaction and rollback

- **Status:** E
- **Existing evidence:** [T02](T02.md), `NumberingTest.php`, `NumberingScreenTest.php`, `FiscalReferenceCalendarTest.php`
- **Remaining acceptance:** Concurrent target PG fixture and counter/index audit; do not renumber history.

### T02 adoption of defaults (client/employee/contract/invoice/credit note/receipt/supplier bill/PO/expense/journal/payslip/pay run/fixed asset/document, etc.), no typed placeholders

- **Status:** P
- **Existing evidence:** `NumberingAdoptionTest.php`; [T02](T02.md) notes typed reference UI and unsupported adoption questions
- **Remaining acceptance:** Trace every `config/numbering.php` type to actual creator or explicitly absent workflow; owner/accountant scoped posting changes remain B.

### T02 numbering settings, readable chips/advanced pattern, override/fallback, mobile selection, client short code

- **Status:** E/P
- **Existing evidence:** T02 review rounds, [client code](T02-client-code.md), `NumberingScreenTest.php`, `ClientShortCodeEditTest.php`
- **Remaining acceptance:** Test each pattern on mobile and exact fiscal-year dates; production counter migration rehearsal.

### T02b board project, signed contract project, support reference, short-code contract, transactional allocation, staff/client display

- **Status:** E
- **Existing evidence:** [T02b](../lanes/opencode/reports/T02b.md), `DeliveryReferenceNumbersTest.php`, `ClientNewsReferenceTest.php`, `SupportTableTest.php`
- **Remaining acceptance:** Existing historical backfill and actual target counter rehearsal separate operator action.

### T03 entity scope, apply chart, posted journal balancing, journal scope codes, general ledger/trial balance, period controls

- **Status:** E/P
- **Existing evidence:** [T03](T03.md), `ChartOfAccountsTest.php`, `PostingRulesTest.php`, `LedgerReportsTest.php`, `FinancePagesTest.php`, `FunctionalCurrencyIntegrityTest.php`
- **Remaining acceptance:** Source invoice/payment posting integration, reconciled opening/closing/transition policy B; no modification of restricted posting code.

### T03 chart/journals/ledger/trial balance/periods/overview, compact displays, representative demo data

- **Status:** E/P
- **Existing evidence:** T03 reviewer acceptance; [finance navigation](T10-finance-navigation.md), [read privacy](T06-T10-finance-read-privacy.md), `FinanceReadPrivacyTest.php`, `DemoSeedingBoundaryTest.php`
- **Remaining acceptance:** Recheck edit/post/reverse/period denial, amounts unwrapped and reference widths at 1440/390; ensure synthetic/demo boundaries in both staging distributions.

### T04 as-at income and balance sheet, comparisons and drill-down, workbook/CSV/print

- **Status:** E/P
- **Existing evidence:** [income](T04a-posted-management-income-statement.md), [balance sheet](T04b-management-balance-sheet.md), [print](T04d-management-report-print.md), [as-at](T04-finance-as-at-integrity.md), [workbook parity](T04-management-workbook-parity.md), [native balance workbook](T04-native-balance-workbook.md); `ManagementProfitAndLossTest.php`, `ManagementBalanceSheetTest.php`, `ManagementWorkbookTest.php`, `ReportCurrencyIntegrityTest.php`
- **Remaining acceptance:** Actual statutory classifications and accountant-approved policy B; verify PDF requirement versus browser print, literal precision/drill-down and comparative scope.

### T04 cash-flow statement

- **Status:** P/B
- **Existing evidence:** [posted cash movements](T04c-posted-cash-movements.md), `PostedCashMovementsTest.php`, `PostedCashPositionTest.php`
- **Remaining acceptance:** Posted movement report is not statutory cash flow. Classifications, cash-flow statement reconciliation and approved policy B.

### T05 cash and bank accounts, recorded transaction import/comparison/matching and reconciliation

- **Status:** E/P
- **Existing evidence:** [bank import](T05a-bank-statement-import.md), [matching](T05b-explicit-bank-matching.md), [comparison](T05c-bank-statement-comparison.md), [reconciliation](T05-bank-reconciliation.md), [recorded evidence](T05-recorded-bank-evidence.md); `BankStatementImportTest.php`, `BankStatementComparisonTest.php`, `BankTransactionMatchTest.php`
- **Remaining acceptance:** Full supplier dues, bank/mobile money live feed and forecast inputs not proven; as-at and concurrent reconciliation controls.

### T05 current receivables, exact posted cash positions and forecast

- **Status:** P/B
- **Existing evidence:** [cash position](T05d-posted-cash-position.md), [receivables](T05-receivables-due.md); `ReceivablesDueTest.php`, `PostedCashPositionTest.php`
- **Remaining acceptance:** Full finance forecast absent, require approved sources and semantics (B), then implement and validate scenario/timing.

### T06 effective fiscal-year tax configuration, review/audit, invoice draft tax estimate; exact issued invoice read

- **Status:** E/P
- **Existing evidence:** [tax draft](T06a-draft-tax-estimates-backend.md), [review](T06b-T07b-financial-configuration-review-backend.md), [draft application](T06d1-unpublished-reviewed-invoice-draft-tax.md), [issued reader](T06d2-issued-invoice-reader-foundation.md), [aggregate read](T06d2-finance-aggregate-reads-backend.md); `DraftInvoiceTaxEstimateTest.php`, `ReviewedDraftInvoiceTaxEstimateTest.php`, `ReviewedInvoiceDraftTaxApplicationTest.php`, `IssuedInvoiceTaxBillingReadTest.php`, `FinancialConfigurationReviewTest.php`
- **Remaining acceptance:** Production VAT rate, effective periods, exemptions/filing policies, payable/receivable posting rules B; actual VAT invoices/bills and statutory return/filing not completed.

### T07 employer/fiscal payroll configuration, reviewed draft salaries/benefits/contributions estimates, register

- **Status:** E/P
- **Existing evidence:** [payroll draft](T07a-draft-payroll-estimates-backend.md), [reviewed estimates](T07c-reviewed-draft-payroll-estimates.md), [discovery](T07c-reviewed-payroll-discovery.md), [bilingual register](PAYROLL-official-bilingual-register.md), [voucher lock](PAYROLL-voucher-transition-lock.md), [reprepare lock](PAYROLL-run-reprepare-lock.md); `DraftPayrollEstimateTest.php`, `ReviewedDraftPayrollEstimateTest.php`, `ReviewedPayrollDiscoveryTest.php`, `PayrollEmployerConfigurationReviewTest.php`, `PayrollRunReprepareTest.php`, `PayrollVoucherTransitionTest.php`
- **Remaining acceptance:** Authorized statutory payroll, contribution declaration, pay slip and posting use requires production rules and implementation B; confirm period-specific precision.

### T08 governance calendar, policy evidence, review/withdrawal, controls and protected role links

- **Status:** E/P
- **Existing evidence:** [calendar](T08-governance-review-calendar.md), [withdrawal](T08-governance-review-withdrawal.md), [controls evidence](T08a-controls-evidence.md), [jurisdiction review](T08b-jurisdiction-review-backend.md), [terminal approvals](T08c-terminal-approval-integrity.md), [visibility](T08d-approval-visibility.md), [links](T08e-protected-review-links.md); `GovernanceReviewCalendarTest.php`, `ControlsEvidenceTest.php`, `TerminalApprovalTest.php`, `ApprovalVisibilityTest.php`, `FinancialConfigurationReviewLinkTest.php`
- **Remaining acceptance:** Rule-derived filing dates, retention, complete ISO/data-protection control policy are not certified (B), complete control workflow checks (P).

### T09 entity-functional currency integrity, no mixed aggregates, dated directional reporting rates

- **Status:** E/P
- **Existing evidence:** [functional currency](T09-functional-currency-integrity.md), [posted currency](T09-posted-currency-read-integrity.md), [reporting rates](T09-reporting-rate-register.md); `FunctionalCurrencyIntegrityTest.php`, `ReportCurrencyIntegrityTest.php`, `ReportingRateRegisterTest.php`
- **Remaining acceptance:** Actual FX conversion, rate provenance and accounting translation/eliminations/group consolidation B/O; do not imply conversions already supported.

## Staff and client UX, navigation and language (M2)

### T10 original all-workspace premium UI, shared tokens, warm surfaces, compact cards, aligned controls, help tips, meaningful icons and accessible states

- **Status:** P
- **Existing evidence:** [premium rollout](workspace-premium-rollout-plan.md), [pilot](workspace-premium-pilot.md), [direction/delivery](workspace-premium-direction-delivery.md), [sales/marketing](workspace-premium-sales-marketing.md), [chiselled correction](workspace-premium-chiselled-correction.md), [operations governance](T10-operations-governance-living-ui.md), [deep registers](T10-deep-registers-onboarding-delivery-proposals.md), [finance assets](T10-fixed-assets-living-ui.md), [reporting](T10-reporting-compact-overview.md)
- **Remaining acceptance:** 52 staff destinations × both languages × desktop/phone × light/dark; actual role and workflow checks, not just route visits. Include empty/error/denied/modal/keyboard, all deep sections.

### T10 documents: Compose/preview editor, typography, logo/tagline, physical page footers, persist/unsaved revision

- **Status:** P
- **Existing evidence:** [document studio](workspace-premium-document-studio.md), [footers](workspace-document-physical-footers.md), [persistence](T10-document-studio-persistence.md), [unsaved guard](T10-document-unsaved-history-guard.md), [word footer](T15-document-word-footer.md), [word tagline spacing](T15-document-word-tagline-spacing.md), [issue date](T15-document-issue-date.md); `DocumentStudioStationeryTest.php`, `DocumentStudioHandoffTest.php`
- **Remaining acceptance:** Verify every actual template, export/document and multi-page footer in EN/FR; test print/export boundaries, all dialogs.

### T10 People onboarding/privacy/leave and payroll read permissions

- **Status:** E/P
- **Existing evidence:** [onboarding privacy](T10-onboarding-privacy.md), [mobile summary](PEOPLE-onboarding-mobile-summary.md), [leave](T10-employee-leave.md), [payroll privacy](T10-people-payroll-privacy.md); `OnboardingPrivacyTest.php`, `EmployeeLeaveRequestTest.php`, `PeoplePayrollPrivacyTest.php`
- **Remaining acceptance:** Verify employee, manager, HR roles and mobile actual transitions.

### T10a one date/time/money formatter (source files in detailed brief), correct selection of EN/FR locale

- **Status:** E/P
- **Existing evidence:** [T10a](../lanes/codex/reports/T10a.md), `FormatLocaleTest.php`
- **Remaining acceptance:** Audit remaining direct formatter/number/date usage on every workspace including exports and authored values; no duplicate formatter.

### T10b shared DataTable mobile cards, title/meta/hidden fields, sort/filter/search/paging/row menu/selection/server mode

- **Status:** E/P
- **Existing evidence:** [T10b](../lanes/codex/reports/T10b.md), `FinancePagesTest.php`, `SalesTableTest.php`, `SupportTableTest.php`, `InboxTableTest.php`
- **Remaining acceptance:** Actual 390px light/dark all representative row actions and server roundtrips, not merely no document overflow.

### T11 branded client spaces, project logo/cover, timeline, approvals/files/messages/support and privacy

- **Status:** E/P
- **Existing evidence:** [branding](T11-project-branding.md), [localization](T11b-portal-localization-preview.md), [staff privacy](T11c-staff-portal-privacy.md), [support history](T14-client-portal-support-history.md), [contact invitations](T14-client-contact-invitations.md); `ProjectBrandingTest.php`, `StaffPortalPrivacyTest.php`, `PortalAndSupportTest.php`, `ClientContactInvitationTest.php`, `PhaseGateTest.php`, `DeliverablePublicationTest.php`
- **Remaining acceptance:** Actual client role matrix, secure file and approval workflows, branded configuration and invitation delivery on staging; provider/host authorization B.

### T11a one approval action, no repeated feed/panels, compact 1500px overview, responsive actions and file split

- **Status:** E/P
- **Existing evidence:** [T11a](../lanes/codex/reports/T11a.md), `DeliveryControlTest.php`, `PhaseGateTest.php`, `PortalSupportTest.php`
- **Remaining acceptance:** Actual desktop 1440/1180 and phone 390, approve/request changes and file review, latest news links, compactness and decomposition review.

### T12 staff/client shell ownership, sidebar group hierarchy from Direction to Settings, contextual menus only once, Process health

- **Status:** E/P
- **Existing evidence:** [shell ownership](T12-shell-ownership.md), [settings](T12-settings-navigation.md), [people](T12-people-navigation.md), [process health](T12-procurement-process-health.md), [procurement approval](T12-procurement-approval.md); `PeopleNavigationTest.php`, `ProcessHealthTest.php`, `ProcurementApprovalWorkflowTest.php`; evening actual 10 groups/three taps
- **Remaining acceptance:** Test every nested destination and back/deep links with roles, desktop/mobile, keyboard. No duplicated navigation or hidden essential destinations.

### T15 foundation: EN/FR middleware, locale profile switch, shared JSON, interpolation/pluralization, ledger/pack bilingual fallback

- **Status:** E/P
- **Existing evidence:** [T15](T15.md), `TranslationKeysTest.php`, `FormatLocaleTest.php`, `PreferencesAndSessionsTest.php`, `JurisdictionScreenTest.php`, `NumberingScreenTest.php`
- **Remaining acceptance:** Original five surfaces accepted; all deep screen/validation/placeholder/aria/help strings require fresh inspection. Do not translate authored data or invent official account terms.

### T15 extensions: Finance, Sales, People, Marketing, Delivery, CMS, Permission/Locale builder, documents, dashboard units/chart, previews

- **Status:** P
- **Existing evidence:** [finance journals](T15-finance-invoices-journals-localization.md), [sales directories](T15-sales-directory-localization.md), [people hiring](T15-people-organisation-hiring.md), [CMS](T15-cms-offers-register-localization.md), [locales permissions](T15-locales-permissions.md), [delivery](T15-delivery-portfolio-localization.md), [staff/client](T15-staff-client-spaces-localization.md), [dashboard](T15-dashboard-units-localization.md), [chart](T15-chart-localization.md), [editor preview](T15-editor-preview-localization.md)
- **Remaining acceptance:** Performance chrome and shared control gaps found in M2 audit; remaining EN/FR audit includes short French, no overflow, linked authored values and accessibility.

## Public marketing, integrations and engineering (M3–M5)

### T13 public home, services, work/concepts, pricing, discover/brief, contact, resources, articles, story, careers, landing pages

- **Status:** P
- **Existing evidence:** `WebsiteTest.php`, `WebsiteSeoTest.php`, `PublicBuilderPageTest.php`, [public SEO](T13d-public-seo.md), [landing starter](T13-landing-starter-description.md), [published catalogue callout](T13f-published-catalogue-callout.md), [alias identity](T13h-catalogue-public-alias-identity.md)
- **Remaining acceptance:** M3 audit finds 60 fixed EN/FR routes and nine actual catalogue offers, not eight listed in brief. Dedicated offer route/prefill and truthful CTA, retired/unpublished fallback, complete actual published dynamic routing and all page-family visual/functional checks. No fabricated case studies, results, logos, team, policy/response promise.

### T13 shared Sales enquiry endpoint and attribution (page/offer/campaign/UTM/referrer/language), landing campaign binding

- **Status:** E/P
- **Existing evidence:** [campaign link](T13a-campaign-enquiry-link.md), [contact locale](T13g-contact-locale-attribution.md), `PublicEnquiryAttributionTest.php`, `MarketingPlannerTest.php`, `MarketingWorkflowTest.php`
- **Remaining acceptance:** Automatic binding per landing and offer, receipt/assignment and real content; verify valid/invalid submission, localized errors. No real email/send without consent.

### T13 conversion blocks, editorial tools, SEO/title/description/OG/canonical/structured data/sitemap/hreflang, public consent and media

- **Status:** P/O
- **Existing evidence:** [page-builder workbench](publishing-page-builder-workbench.md), `LandingPageDescriptionTest.php`, `PageBuilderSectionSettingsTest.php`, `PageBuilderWorkbenchTest.php`, `WebsiteSeoTest.php`, `MediaSlotsTest.php`
- **Remaining acceptance:** Published-only dynamic sitemap, per-page descriptions, offer schema/CTA, conversion blocks and media/resource download matrix; social proof permission and visit tracking consent B.

### T13 per-page and campaign funnel visit → enquiry → qualified → proposal → signed → linked project → recognized revenue

- **Status:** P/B
- **Existing evidence:** [campaign counts](T13b-campaign-counts.md), [signed results](T13-signed-campaign-results.md), [proposal progress](T13-campaign-proposal-progress.md), [linked projects](T13-campaign-linked-delivery-projects.md), [page results](T13-website-page-results.md); `CampaignResultsTest.php`, `CampaignSignedResultsTest.php`, `WebsitePageResultsTest.php`
- **Remaining acceptance:** Tracking and consent, conversion denominator and attributable recognized revenue absent; signed amount must not be labeled revenue.

### T12+ integration desk: provider identity, permission, narrow Slack, Google Drive, HubSpot and GitHub pilot

- **Status:** E/P/B
- **Existing evidence:** [provider plan](integrations-provider-plan.md), [first connections](integrations-first-connections.md), [GitHub CI pilot](T12-github-ci-pilot.md), [HubSpot](integrations-hubspot.md), [Google Drive copy](google-drive-copy.md); `SlackWebhookIntegrationTest.php`, `GoogleDriveConnectionTest.php`, `GoogleDriveCopyTest.php`, `HubSpotConnectionTest.php`, `HubSpotCompanyPreviewTest.php`, `GitHubCiTest.php`, `IntegrationPrivacyTest.php`
- **Remaining acceptance:** Actual credentials/consent/delivery/refresh/dispatch B; WhatsApp/AI remain planned, no simulated result as production connection.

### T14 indexes: additive per FK/list, audit read-only

- **Status:** E/P
- **Existing evidence:** [foreign keys](T14-foreign-key-indexes.md), [default indexes](T14-default-list-indexes.md), [finance/people/media indexes](T14-finance-people-media-list-indexes.md); `IndexAuditTest.php`, `DefaultListIndexesTest.php`, `DefaultFinancePeopleMediaListIndexesTest.php`; prior fresh PG 734 validated FKs, missing matching indexes 0
- **Remaining acceptance:** Repeat exact candidate and target query plans/index usage; zero missing FKs not proof of every filter/sort index.

### T14 lazy loading and architecture, per-overview and list budget, no N+1

- **Status:** P
- **Existing evidence:** [lazy load guard](T14-lazy-loading-guard.md), [dashboard reads](T14-dashboard-readmodels.md), [dashboard budget](T14-dashboard-view-query-budget.md), [strategy](T14-strategy-query-budget.md), [directory](T14-member-directory-queries.md); `LazyLoadingGuardTest.php`, `DashboardTest.php`, `DirectionWorkspaceTest.php`, `MemberDirectoryQueriesTest.php`, `ModuleIsolationTest.php`
- **Remaining acceptance:** Existing 23 budget tests not all lists; measure ordinary/complex PG at proposed volumes, repeated SQL fingerprints and p95; large page/module decomposition without architectural churn.

### T14 bounded lists and read model payloads

- **Status:** P
- **Existing evidence:** [reporting payload](T14-reporting-visible-payload.md), [payroll batching](T14-payroll-dashboard-preview-batching.md), [support inbox](T14-support-inbox.md), [support history](T14-support-reply-history.md), [duplicate advisory](T14-contacts-targeted-duplicate-advisory.md), [revision budget](T14-cms-revision-budget.md), [media batch](T14-media-list-usage-batch.md), [document template](T14-document-template-budget.md), [notebook](T14-notebook-performance.md); `ReportingPayloadScopeTest.php`, `PayrollDashboardBatchTest.php`, `SupportInboxBudgetTest.php`, `SupportReplyHistoryTest.php`, `ContactDuplicateAdvisoryTest.php`, `CmsRevisionReadTest.php`, `PageBuilderRevisionReadTest.php`, `DocumentStudioHistoryLimitTest.php`, `DocumentStudioTemplateBudgetTest.php`, `NotebookTest.php`
- **Remaining acceptance:** Lead import unbounded contact hydration, People/Payroll/Delivery/Sales lists, shared props and repeated public media reads; benchmark before optimizing.

### T14 queue all notifications and expensive exports/imports/media/outside requests, observable retry/completion

- **Status:** P/O
- **Existing evidence:** [portal mail queue](T14-portal-mail-queue.md), [media ingest](T14-media-ingest-publication-integrity.md), [media rendition recovery](T14-media-rendition-write-recovery.md), [ledger CSV](T14-full-ledger-csv.md); `VerificationNotificationTest.php`, `MediaRenditionWriteTest.php`, `MediaPublicationWriteTest.php`, `LedgerCsvExportTest.php`
- **Remaining acceptance:** Actual async jobs/worker restart, throughput/retry/permissions; Finance exports, statement imports and reporting still synchronous. Preserve restricted finance paths.

### T14 cache keys/owners, after-commit invalidation, no sensitive totals or signed-in page caching

- **Status:** E/P
- **Existing evidence:** [cache lifecycle](T14-cache-lifecycle.md), `CacheLifecycleTest.php`
- **Remaining acceptance:** Existing five owner families need real Redis rollback/race/isolation verification and inventory across all features.

### T14 Octane compatibility/no static request leakage and maintainability

- **Status:** P/B
- **Existing evidence:** architecture guide, `ModuleIsolationTest.php`, [production host readiness](T14-production-host-readiness.md)
- **Remaining acceptance:** Audit per-request scope, architecture and large components. Octane runtime depends on owner's host selection; not required to prove correctness or choose unapproved host.

### T14 frontend lazy and performance budget

- **Status:** P
- **Existing evidence:** [notebook performance](T14-notebook-performance.md), route glob splitting, prior build and settled route crawl
- **Remaining acceptance:** Measure bundles/CSS, LCP/CLS/INP or interaction latency, 25/500/10k rows, 1/5/20 concurrent sessions; performance gates in release plan. No unmeasured speed assertion.

### M5 native and container staging, fresh install, configuration, backups and recovery, service health, invite-only/security

- **Status:** P/B
- **Existing evidence:** [preflight](T-production-preflight.md), [host readiness](T14-production-host-readiness.md), [restore](T14-postgres-media-restore-rehearsal.md), [invite-only](T14-invite-only-admission.md), [demo seeding](OPS-demo-seeding-boundary.md); `ProductionPreflightTest.php`, `InviteOnlyAdmissionTest.php`, `DemoSeedingBoundaryTest.php`, `PrivatePasswordRecoveryTest.php`, `StaffEmailInvitationTest.php`; prior synthetic restore 653 file hashes and same key / wrong-key rejection
- **Remaining acceptance:** Build independent distributions; rehearse boot, health, authenticated workflows, worker/scheduler, migration/rollback and restore. Real host HTTPS, cookies/ingress, private services, SMTP, backup escrow and egress B.

## Cross-cutting release gate (M6)

Prior exact baseline report records 510/528 SQLite tests passing (18 environment-specific skips), 10,050 assertions, whole static/build checks, settled 104/104 staff route visits (EN desktop/FR phone), and 10 workspace groups reached within 3 taps. These are strong existing regression evidence but do not certify the whole release: all deep screens, client/public workflows, all language/theme/role combinations, unmeasured performance, the two staging distributions and owner/legal prerequisites remain explicit. Re-run all mandatory whole-repository checks once at the exact final candidate and record outputs, SHA, browser evidence and review. No live production data, provider credentials, statutory assumptions, or actual staging activation on an unapproved host.

## Verified checkpoint · 22 December, 20:54 UTC

Baseline plan and ledger plus 21 additional small, independently reviewed and exact-green changes are merged through [PR #174](https://github.com/elcomware/workspace/pull/174), main `053c1e7ae551443503d6bb888b40e019f5409b89`. This checkpoint supplements the original scope rather than converting partial tasks to accepted. The individual reports record reproduction, local checks, scope and remaining limitations.

| Gate                  | New evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | Remaining acceptance                                                                                                                                                                                                   |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| M0 scope              | This ledger and maturation plan; reviewed slices #153–174                                                                                                                                                                                                                                                                                                                                                                                                                                 | Keep evidence current; do not close whole T01–T15 tasks on partial fixes.                                                                                                                                              |
| M1 business workflows | [Concurrent PostgreSQL numbering](M1-numbering-concurrency.md), [legacy project references](M1-legacy-project-reference.md), [internal document references](M1-document-internal-reference.md)                                                                                                                                                                                                                                                                                            | Remaining creator coverage, historical transition, actual role and denial workflows; accounting/statutory/FX configuration and external approvals remain blocked separately.                                           |
| M2 product UX         | [Strategy contextual navigation/language](M2-strategy-navigation-language.md), [Strategy overview language](M2-strategy-overview-language.md)                                                                                                                                                                                                                                                                                                                                             | All remaining staff/client sections, dialogs and state interactions; complete document template/export and client invitation workflows; EN/FR, mobile and dark visual evidence per route.                              |
| M3 public website     | [Public content authority](M3-authoritative-public-feed.md), [public copy and SSR](M3-public-copy-ssr.md), [route/metadata audit](M3-public-route-audit-metadata.md), [pricing spacing](M3-pricing-spacing.md), [contact placeholders](M3-public-contact-placeholders.md), [published pages sitemap](M3-published-sitemap.md), [offer detail](M3-published-offer-detail.md), [offer sitemap](M3-published-offer-sitemap.md), [offer enquiry attribution](M3-offer-enquiry-attribution.md) | Real legal/contact/consent approval, all remaining published-page interactions and downloads, broader keyboard/role checks, verified provider configuration. No invented case studies, customers or production claims. |
| M4 performance        | [PostgreSQL baseline](M4-first-postgresql-baseline.md), [translation transfer](M4-translation-transfer.md), [lead import history](M4-lead-import-history.md), [established Finance read](M4-established-finance-read.md), [billing reuse](M4-billing-report-list-reuse.md)                                                                                                                                                                                                                | Finance report query count improved from 52 to 46 but remains above the target. Actual Redis, workload/latency budgets, query growth and concurrent load need measurement. No claim of universal absence of N+1.       |
| M5 staging            | [Staging preparation](M5-staging-preparation.md), [SSR loopback](M5-ssr-loopback.md)                                                                                                                                                                                                                                                                                                                                                                                                      | Native and container rehearsals on authorized target hosts, actual secret/environment setup, TLS, health, backup/restore, queue and cache verification. No deployed staging URL or live credentials.                   |
| M6 release            | No acceptance claim                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Exact full candidate checks, journey and performance evidence, security and owner/host approvals still required.                                                                                                       |

Latest full local run before the next M2 slice: 545 tests (527 passed, 18 skipped), 10,376 assertions, PHPStan, Pint, frontend and production SSR checks. This is evidence for the tested tree and environment only: not proof of complete T01–T15 acceptance, real provider integration or production readiness. Current next slices follow the M2 screen/workflow inventory, M4 measured read budgets and M5 staging rehearsal requirements in the original plan.

## Verified checkpoint · 22 December, 21:30 UTC

28 independently reviewed, exact-green PRs #153–180 merged, main `4597336a1a56c3f858ec4ad0e785fef7285cf2d2`. Subsequent gate evidence since the 20:54 checkpoint:

- M2: [Annual review workbench](M2-performance-review-workbench.md) (complete synthetic individual review through acknowledgement), [Account preferences](M2-account-preferences-language.md) (fresh-browser persistence and 12 locale/theme/size combinations), [Client dashboard and workflow](M2-client-dashboard-and-workflow.md) (actual scoped download, decisions, messages, support and French reviewer comment; 12 home combinations and both mobile views). These are verified scoped slices; remaining profile/security/session pages, broader document/private role journeys and full screen inventory remain open.
- M4: [Jurisdiction ancestry](M4-jurisdiction-account-ancestry.md) and [Dashboard display query reuse](M4-dashboard-display-summary.md) reduce duplicate SQL. [Exact local PostgreSQL+Redis warm workload](M4-redis-warm-kernel-workload.md) has 90 warmups and 900 measured requests, zero failures, but query/latency budgets and staging network/soak remain open.
- Full latest local 548 tests (530 passed, 18 expected skips), 10,431 assertions; targeted PG client 3/235. Exact hosted CI and independent review of #180 passed. No production sign-off.
- **New owner-approved scope:** [Performance and Strategy cascade](../../tasks/RELEASE-performance-and-strategy-cascade-20261222.md) P1–P7. Current individual appraisal is E for its verified flow only; collective/bulk evaluation, questionnaire builder, manager-validated strategic contributions, measurable roll-up and calibrated development matrix are O. They now enter M1/M2/M4 and M6 acceptance; do not conflate strategic KPI actuals with staff performance grades. M5 actual native/container rehearsal still requires evidence on a controlled environment.

## Verified checkpoint · 23 December, 10:48 UTC

Main `b7b0c90e4b068b19fdb86bd8fd018ab2672eecb0` contains the separately reviewed and exact-green PRs through #269, including report-only #270. This is an evidence update, not blanket task acceptance. Original T01–T15, P1–P9, and M0–M6 remain the scope; do not replace them with the number of merged PRs.

- **M1 / T01–T09:** [bank liability evidence Stage 0](T05b-posted-liability-evidence-stage0.md), [cash scenario](T05a-cash-scenario.md) and the prior posted/read records define bounded management evidence. No assertion of verified supplier balance, statutory tax/payroll filing, source invoice posting, FX/consolidation or real accountant approval. Stage 1 internal assertion/review is still in separate draft #272; no exposure before correction/supersession, verified supplier and settlement criteria.
- **P1–P7:** versioned and confirmed rosters, [rich-text templates](P2-template-authoring-and-richtext.md), [contributions](P3-contribution-workspace.md), [canonical KPI source policy](P4-source-configuration.md), [role-aware collective questionnaires](P5e-questionnaire-reassignment.md), [weighted scoring and moderation](P6b3-moderation-workbench.md), [private receipts](P6b4b-private-result-receipts.md) and [development matrix](P7b-development-matrix-ui.md). Existing synthetic workflow evidence is not a full annual appraisal cycle on actual personnel.
- **P8:** [Personal My Work](P8b-private-my-work.md), [calendar view](P8c-calendar-view.md) and [explicit selected occurrence Google sharing](P8d4h-personal-calendar-consent-ui.md). Actual browser used synthetic data and fake provider; real OAuth consent, remote delivery and disconnect on an authorized account remain open.
- **P9:** [exact B4W scorer](P9a-b4w-scoring-core.md), [five-point annual score](P9c7-five-point-b4w.md), [published year side by side](P9d1-published-year-side-by-side.md), and [comparable same-year weighted movement](P9-company-publication-movement.md). Normalized People × Process × Purpose geometric mean preserves missing versus true zero and records pinned rules/evidence. Different methods/windows do not imply attribution or causality. No invented real attainment.
- **M2 / T10–T12 / T15:** [role-aware navigation](T12-role-aware-navigation.md), [expanded bilingual vocabulary](T15-expanded-translation-coverage.md), [document studio persistence](T10-document-studio-persistence.md), [session management](M4-session-management.md), and [client file SSR correction](T11-portal-file-link-ssr.md); actual EN desktop/FR dark mobile journeys, scoped privacy and safe actions verified by each report. Full route×language×theme×width×role interaction matrix and every dialog are not independently complete.
- **M3 / T13:** [public offer and resource journeys](M3-public-offer-resource-journeys.md), authoritative offer/contact attribution, explicit public content and SEO gates as above. No invented marketing proof, production contact consent, broad live provider verification or tracking/revenue claim.
- **M4 / T14:** [ranked Sales reuse](M4-sales-ranked-facet-reuse.md), [Delivery route family](M4-delivery-route-family.md), [Finance route families](M4-finance-route-families.md), and [route-owned CSS](M4-route-owned-locale-portal-css.md). Recovered integrated local whole test run recorded 749 passed, 24 expected skips, 17,282 assertions; compatible PostgreSQL 25/1,173 and FK audit zero. Bounded workload and soak local diagnostic completed 51,843 successful HTTP requests. This evidence predates new final source. Owner-local CSS: 15/15 mobile cold samples, CLS0; Finance/MyWork JS and staff CSS above limits at that checkpoint. Finance standalone entry #271 in draft has measured improvement, but not yet merged. Do not infer universal absence of N+1, final throughput or all route asset budgets from scoped checks.
- **M5:** exact pre-final archive `06b98112b6f3fafab6294c2c0d188230ada3124e` passed archive integrity, [disposable native-style HTTPS/PG/Redis/worker/synthetic email rehearsal](M5-disposable-native-staging-rehearsal.md) and [disposable backup/restore](M5-disposable-native-restore-rehearsal.md). Actual private/public media, scoped access and posted ledger CSV reproduced byte-for-byte, no replayed external sends. Lab uses loopback TCP PHP-FPM, not real native service user / Unix socket / systemd, OCI or container host. Production RPO/RTO, external provider consent, key escrow, offsite retention, target host smoke and rollback remain unverified.
- **M6:** no final acceptance. Repeat exact whole-candidate gate after all remaining code, prove actual supported hosts, build both distribution paths, and record explicit blockers without inventing statutory or production evidence.
