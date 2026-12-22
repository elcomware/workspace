# Premium Document Studio and document family designs

## What I did

Implemented eight actual document-family treatments in the shared editor and print paper renderer, without changing the authored text, business data, template IDs or explicit custom stationery. Letter, Email and Offer use clean correspondence; Report focuses on milestones and sections; Publication has an editorial masthead; Proposal distinguishes the client brief/scope; Agreement has formal double rules; Pay statement uses structured, tabular-numeric typography. All are editable examples, not issued payroll/legal documents. Refined the chooser, composition controls and preview, translated primary workbench controls, catalogue labels, document kinds, paper status and export actions with stable tab IDs/icons. Remaining existing verbose help/toasts and shared RichEditor toolbar require a separate translation sweep. Never auto-translate user-authored or saved wording.

Real print review exposed two issues: shared preview shadows and light-mode canvas escaped into printed PDFs; print-only white sheet/background and zero shadow now override those studio-specific preview layers. The legacy seeded team template used heading/salutation instead of title/text, and its migrated brand had a blank organisation, so it originally opened an empty proof. Read-only compatibility mapping restores the actual legacy heading and salutation and falls back to the actual organisation name when missing. No stored template or brand bytes are rewritten. A focused regression failed before this mapping and passed after.

## Checks

- Integrated local Pest: `{"tool":"pest","result":"passed","tests":288,"passed":287,"assertions":3781,"duration_ms":35829,"skipped":1}`; PHPStan zero errors, Pint passed, module boundary `0 refs`, token audit `TOTAL {} dry run`. This local tree includes the separate additive index regression; exact hosted CI remains required for this isolated branch.
- Actual build and typecheck: `npm run build:ssr` exit 0; `npm run types:check` exit 0; scoped lint/format passed.
- Targeted legacy red: `brands.0.organisation` expected Legacy Studio QA, actual empty. Green: `{"tool":"pest","result":"passed","tests":2,"passed":2,"assertions":60,"duration_ms":2064}` (legacy and existing handoff/save/version regression).
- Fresh disposable PostgreSQL seed: `Media storage is healthy.`; `Missing foreign-key indexes: 0`. No owner database migration and no migration changes in this PR.
- Actual Chromium: eight distinct built-in templates selected in the chooser, then complete fictional handoffs, actual Print/PDF click invocation and one A4 page each. Saved team template also now opens and prints actual original wording. Every built-in preview checked desktop and mobile without overflow; actual saved draft reopen; version kept old stationery footer and wording after shared stationery changed. French publication preview and PDF, actual editable Word and unsent EML downloads; no browser JS errors in the main QA flow.
- Long synthetic report: 26 ordered sections across seven A4 pages, including natural overflow and a deliberate appendix page break. Verified every numbered section plus final marker via text extraction; visual raster review every page. No UI chrome or preview shadow/background remains on the pages.
- Word downloaded archive validated intact; document XML retains accented French title, recipient and body and embedded PNG logo. Email file has accented subject and both plain/HTML alternatives and logo. No delivery. Visual Word/editor interoperability not claimed; it uses a separate renderer and was structurally inspected only.

## Screenshots and documents

Private actual proofs: template gallery, desktop/mobile previews for all eight built-ins; 8 one-page A4 PDFs, saved legacy one-page letter, French one-page publication and seven-page long report. Rasterized every physical page for review. Word and unsent EML sample retained as QA evidence.

## Self-review and boundaries

The canonical brand action colour remains; format family accents are restrained and contrast-friendly. No invented rows, signatures, prices or payroll facts. Existing template selection, custom brand selection, authored content, versioning and export semantics preserved. Existing logo may intentionally be blank (text-only); no fabricated asset. In French, user-entered document content and default English starter wording are not automatically translated. Print footers follow the actual content and are kept together, rather than forcing a fixed position that could overlap long documents.

## Data

Only synthetic, isolated data; no owner files/DB, customer email or external publication. Legacy compatibility is read-only until user explicitly saves a new version. No schema, workflow or lockfile edits.

## Speed

No new query, index, cache or queue in this document slice.

## Gaps

Preview page guide is approximate; actual PDF uses native pagination. Do not promise identical preview/Word/PDF bytes. Visual Word interoperability, right-to-left content and very unusual custom uploaded logos need separate coverage; they were not part of the verified two-language print test. Later UI translation pass should cover all remaining verbose helper and shared-editor labels. Production readiness remains separate.
