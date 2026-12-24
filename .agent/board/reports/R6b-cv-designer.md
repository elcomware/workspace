# R6b · Private local CV designer

## Delivered

- Bilingual free tool discoverable in Resources, canonical /en/cv/ and /fr/cv/ routes. Three distinct layouts (classic, modern and plain single-column ATS-oriented), a live A4 preview, font and custom accent colour, compact spacing and structured personal profile, experience, education, skill and language sections.
- Add/remove up to five entries per experience/education section; optional local PNG/JPG/WebP photo with decode and bounds checks, no photo in the ATS-oriented layout. Confirm before clearing, and release local image URLs. Native browser print or Save as PDF; not a DOCX exporter or an ATS acceptance guarantee.
- Input exists only in component memory and optional local image object URL. No account, submit handler, backend endpoint, upload, saved draft, network data transfer or storage of CV values. Existing public theme preference remains separate. A long CV flows to additional A4 pages without truncating its entries.

## Verified

- Red before the route existed (404); green 15 focused tests / 179 assertions covering canonical routes, public dictionary, source privacy and print regression. 5,346 aligned canonical keys in each language, bounded public pack 697; full frontend formatting/lint/types and client/SSR build, scoped Pint.
- Real native PHP, supervised SSR and Chromium in isolated synthetic environment. English and French Resource library to CV, editing profile and structured rows, adding/removing, local photo decode, selecting three templates, phone width 390px without overflow, actual native PDF print in all six locale/template combinations (one A4 page each, selectable entered text), reloading clears data and photo. Zero page errors or CV submission requests; no example identity in URL/history/local or session storage.
- Long French CV stress with five experience and five education entries, custom colour/font, compact mode, actual dark theme and confirmed clear. Poppler checked all ten ending markers in its multi-page PDF. Inspected actual desktop, dark, mobile and PDF raster captures. Paper stays white regardless of app theme.
- French single-column print portability: real two-page A4 PDF, no photo, name and contact first, chronological section order, all six entry markers and final-page marker exactly once in plain Poppler extraction. This does not guarantee a hiring portal will parse every CV.
- No workflow, lockfile, migrations, live site, actual personal data or external PDF service. Production review and the agreed Workspace screen-by-screen review are separate.
