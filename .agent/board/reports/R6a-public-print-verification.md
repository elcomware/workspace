# R6a · Actual PDF verification for free tools

## Delivered

- Discovered real blank A4 output from the letterhead designer, workflow planner and launch readiness check. The body child rule hid the Inertia app before printing. Letterhead also had two near-identical stylesheets loaded from separate paths; a fix in one did not fix the other.
- One canonical public letterhead sheet, scoped print targeting of the main content without hiding its application parent, and an A4 stage print layout with logo, hierarchy, separated report sections and page-break protection. TXT downloads unchanged.
- Local letterhead logo and entered content remain local. No data writes, PDF service, new dependency or workflow changes.

## Verified

- Native local PHP, SSR and Chromium generated eight A4 PDFs (four tools in EN and FR). Before: six blank A4 PDFs, app display none; discovery already worked. After: each PDF contains the relevant title and example details on one A4 page, with the app and main visible. Poppler text extraction confirmed 126–1,304 printable characters per example.
- Additional 390px mobile French letterhead with uploaded synthetic logo, eight paragraphs, ending marker and email footer: one page, all text including final marker, logo, tagline under name and footer at physical bottom. Inspected raster output plus French readiness report. No real data or provider calls.
- Source regression locks the print root and canonical stylesheet. Full frontend check/types/client+SSR builds and scoped Pint.
