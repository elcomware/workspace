# T14 · Procurement and website content registers

The Procurement workspace now moves directly to a purchase-order register, with actionable heading controls, totals separated by currency, approval and order status, localized date and amount formatting, and responsive record cards. Short chips and full amounts stay intact. The Website CMS now opens a searchable bilingual content register with existing list/gallery modes, actual record thumbnails, live/draft counts and existing authorized creation controls. Opening an editor suppresses the list heading instead of duplicating it. Both use the existing shared shell and semantic theme.

## Evidence

Actual isolated PostgreSQL and Chromium: a synthetic purchase order created and persisted; a second USD order produced separate XOF 1,202,500 and USD 250 totals, with the existing order rows retained. The volunteer sees neither Procurement nor CMS creation controls. The website register showed twelve existing synthetic records, search empty/reset and both list/grid selection worked, existing editor opened, and the new article editor opened without publishing. Eight responsive renders at 1440, 1024, 390 and 320; English and French dark mobile proof; no document-width overflow, duplicate visible heading or JavaScript errors. Visual inspection prompted an additional correction to prevent status or currency splitting across lines; French approval labels verified in the running page. Type check and client/SSR build passed. Media Doctor and foreign-key index audit healthy in that rehearsal.

No production access, real orders, public publication or external email. This covers the top-level registers; the shared legacy editor dialog and other CMS deep workflows continue in separate slices.

## Independent review correction

All seven register column headings now use the locale dictionary, including the mobile sort and column chooser. The shared DataTable decides which mobile fields are visible; status, approval and amount are the priority metadata, with other fields available via column selection. No hidden column is duplicated in the reference cell. Actual French desktop header and mobile hide/restore test passed; when Total was hidden, Vendor appeared, and re-enabling Total restored it. Replayed all eight responsive views, French dark and client/SSR build/type checks successfully.
