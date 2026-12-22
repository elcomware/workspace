## What I did

Translated the Dashboard project register, timeline and portfolio controls, My work filters/actions, and the Direction Business units headings and controls. French UI labels are short; progress and count strings use complete locale-specific phrases. Task/project names, member names, unit names/codes/charters, objectives and indicators remain authored data.

## Checks

- Five source blobs compared to GitHub main at d955eb06 before editing. All 99 exercised static or canonical display keys are present in the isolated English and French catalogues; 53 additive keys per locale, with no overlap against the exact main catalogs.
- Scoped formatting, TypeScript, production client and SSR builds passed.
- Synthetic PostgreSQL Chromium: English 1440 and French 390 both passed. Checked My work filters/actions and matching raw status option values; timeline previous/recenter controls, Dashboard Projects and Workload tabs, and the Business units action and unchanged authored unit name. No horizontal overflow or JavaScript exceptions.

## Screenshots

- My work: my-work-en1440.png and my-work-fr390.png.
- Dashboard: dashboard-en1440.png and dashboard-fr390.png.
- Business units: business-units-en1440.png and business-units-fr390.png.

## Self-review against the guide

The My work Open filter and Workload Open series both use the existing status translation (Ouvert in French), not the action label. Their IDs and counts are unchanged.

Only UI messages and accessible labels changed. Task status values are explicit canonical options; filter IDs, link destinations and handlers are unchanged. Shared Strategy status indicators and task-editor copy are outside this five-file slice.

## Data

No data, exports, server routes, permissions or mutations changed. Verification used an isolated synthetic dataset; no task was moved.

## Speed

The change reuses the existing translation hooks and number formatter, without dependencies or new requests.

## Questions and gaps

No outstanding issue within the verified slice. This is not a whole-app translation certification.
