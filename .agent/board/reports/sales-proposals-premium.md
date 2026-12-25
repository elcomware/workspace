# Sales · Premium Proposals

## What I did

- Four compact status filters share the first row with Awaiting review and New proposal.
- The real proposal register keeps its search, filters, CSV, column settings, pagination, reference, currency grouping and linked record actions. Superseded records stay out of the register.
- The editor uses compact shared panels, actual priced items and published offers, notes, date and summary; the offer selector excludes incompatible currencies. All existing draft, share, revise, decline and acceptance routes and permission checks are retained.
- The team document and internal client review use the actual branded printable paper with localized wordmark/tagline, actual scope and terms, and a decision panel. A signed contract reference/start and open project appear only when real linked data exists.
- English and French UI labels have a canonical `sales-proposals` catalogue. Authored proposal titles and terms are preserved as entered.

## Checks

- Checkpoint `f3d5159b8866d28e918248872ae2064f84891d1b`: hosted Actions [51723162562](https://github.com/elcomware/workspace/actions/runs/51723162562), all checks passed, including PHPStan, Pint, full parallel Pest and fresh PostgreSQL migration/seed.
- Final local client and SSR build, TypeScript, format/lint: 1270 formatted files, 534 lint files, zero warnings or errors.
- Translation compiler: 5800 keys each EN/FR, consistent. Module isolation: 0 refs. Proposal CSS token audit: TOTAL {} dry run.
- Final exact hosted commit requires its own CI run; do not infer this from the checkpoint.
- The first write-through attempt encountered a Chromium page crash before mutation. A retry using reduced shared-memory use succeeded: draft PR-2026-101 r2, share and decline r3, revise/share/accept r4, real contract CTR-2026-0001 and Open project visible; FCFA 150,000 retained and zero page errors. See PR comment 8055842571.

## Screenshots

Actual synthetic browser evidence: `Sales-Proposals-actual-browser-proof.zip`, Library `libfile_fde3_f-1587567782c08191a115d0f7aefd8f78_af15f6f097d88191962835064756b0fe`.

24 final captures: six states (register, choose enquiry, details, client preview, decline feedback, edit) × EN light and FR dark × 1440 px and 390 px. Zero viewport overflow and browser page errors. Status filter applied and cleared; modal opened and Escape closed; actual proposal and its decision views opened; revision form entered. These use actual seeded values, not the illustrative three-record mockup.

The final synthetic accepted proposal print was generated and visually inspected as one A4 page (595.92 × 842.88 pt). Fixed an inherited cream background below the printable letter; verified clean white paper, correct wordmark/tagline, record, price and terms. PDF Library: `libfile_fde3_f-1bc5285110a88191a3c5ecedae156f04_af15f6f097d88191962835064756b0fe`.

## Self-review against guide

No repeated page heading, compact summary and decision region, real status and financial values, shared controls, chiselled surfaces, localized labels, responsive layout and print-specific paper. The final visual check prompted smaller panel headings and moving the offer selector into its heading row. The approved existing workflows are preserved.

## Data

No schema or seed changes, no invented legal or tax rates, no new commerce, email, external service or deployment. Existing sharing marks sent and schedules follow-up; it is not an email delivery claim. Client preview is an internal staff workflow for recording the client's decision, not a public signature portal. Only scratch synthetic data was accessed.

## Speed

No new backend queries or data payloads. Existing server props and register table pagination remain. The redesign does not introduce client polling or new network calls.

## Questions and gaps

No standalone contract register, renewals or document delivery system was advertised. Actual contract/project handoff remains the existing acceptance workflow. No changes to shared Sales navigation or model code; the native modal-frame and lead-closure improvements from the Pipeline lane are separate integration changes.
