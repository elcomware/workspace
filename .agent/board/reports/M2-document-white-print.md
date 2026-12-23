# M2 — White physical document paper in dark mode

## Change

Document Studio's named A4 print page now explicitly has a white background and dark ink. A print-only, Document Studio-scoped light color scheme prevents dark workspace preferences from painting native page-margin boxes dark. On-screen theme, authored content and document template brand choices are unchanged.

## Verification

- Actual before: eight built-in formats in EN/light/1440 and eight in FR/dark/390. All 16 browser output actions produced PDF, DOCX and unsent EML; the physical checks failed all eight dark PDFs. Margins and footer background were RGB 18/18/18, footer ink contrast 1.23–1.64:1. The eight light cases passed. The initial image detector was corrected to recognize actual adjacent masthead logo geometry, independently confirmed by viewed PDF renderings.
- Actual after: repeated all 16 captures and independent artifact validation. **16/16** passed. A4 page dimensions, intact body and native footer, white page margins, adjacent embedded logo and small localized tagline, readable bottom footer, DOCX ZIP/XML/embedded logo, unsent EML MIME/CID and no recipients verified. All physical PDF page renderings reviewed. Example FR letter footer ends at 808.82 pt with RGB 255/255/255 background and 14.74:1 contrast; masthead tagline 6.53 pt under wordmark. No page overflow or external sends in the capture.
- Build and SSR passed. Exact source `4cf1964613b3976df7762b7cfafccc027cfc551d`: [hosted CI](https://github.com/elcomware/workspace/actions/runs/51334926563) completed successfully.
- Actual synthetic French PDF before/after evidence delivered to the owner.

## Remaining

Physical Word/Writer rendering and multi-page template acceptance are separate checks. These are generated test drafts, not approved employment, payroll, customer or legal records. No production mail or external provider was involved.

## Extended physical report

A fresh actual French dark-mode 390 px editor generated a 19-page A4 report with a deliberate page break, 128 sequential synthetic section markers, and a custom long footer/contact applied only to the unsaved draft. Independent PDF extraction and raster checks passed every page: all 128 markers once and in order, final marker retained, manual break starts page 2, and complete wrapped footer and contact once per page. The footer occupied y=747.48–808.82 pt on every page, with at least 32.65 pt clearance from body, white margins and 15.2:1 measured footer contrast. A comparator was narrowed to preserve an authored hyphen broken by PDF line wrapping; the visual page and full extracted band confirmed the entire footer. Earlier [physical Word footer report](T15-document-word-footer.md) includes a prior Writer render; the current extension is Chromium physical print only. No actual client data or persistent custom stationery modification.
