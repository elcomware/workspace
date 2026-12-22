# Premium Sales and Marketing overview

Sales pipeline keeps the existing board/list, filters, records, stage actions and contact/editor paths. Adds a distinct action-first overview, real due-follow-up queue (earliest three, existing lead detail), open and won counts and proposal totals **separated by currency**, never summed across currencies. Existing permissions and stage validation unchanged. Marketing campaign planning displays actual planned/ready/complete/overdue counts and the earliest three overdue campaigns; only a permitted manager can open the existing edit action. Schedule and journal content retain existing filters, CMS links and publishing behavior. No claim of sending or publishing to an external platform. Scoped icons/selection use purposeful workspace colour and pressed cuts without edge bars. Both own visible semantic headings suppress duplicated shell heading on the overview only.

## Checks and evidence

Scoped format/lint and TypeScript pass; integrated build and SSR exit 0. Latest integrated PHP/Pint/PHPStan/module/token checks before these visual-only changes were green; exact hosted CI required for this scoped branch.

Actual Chromium against disposable seeded PostgreSQL: 1440, 1024, 390 and 320px per screen, English, French/dark phone; one visible semantic H1 per overview; no viewport overflow or JS errors. Actual Sales text filter cleared due queue, Board/List/Board selected state persisted as existing, due follow-up opened the real record. Added a fictional second USD proposal to scratch data; UI shows separate F CFA 150,000 and US$250.00 totals (not an arithmetic sum). Marketing real overdue campaign editor opens; actual volunteer account sees overdue summary but no create or edit action. Media doctor healthy, FK audit zero. Desktop, phone and French dark screenshots retained privately.

## Boundaries

No query, migration, lock, workflow, authorization, or payment/email/deployment changes. The board/list and actual editing flows are retained; deeper write/publish/drag workflows, locale-specific dynamic content and other workspaces remain to verify. Data used is synthetic, not owner data. Production readiness is separate.
