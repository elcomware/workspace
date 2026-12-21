# 07 · Mistakes the owner already rejected

Each of these happened in an earlier round and had to be redone. Do not repeat them.

## Look and layout

- **Own button or card styles.** Earlier rounds created `op-btn`, `suite-btn`, `dir-btn`, `ml-btn`
  and many custom cards. Use `Button` and `Panel` only.
- **Native `<select>` dropdowns** in tables, toolbars, matrix cells and side panels. Use `Combobox`,
  `StatusChip`, `MemberPicker`.
- **Tall headers that waste space**: a breadcrumb row, then a title row, then a meta row, then a tab
  bar stretched across the full width. Use one header row and the inner sidebar.
- **Tabs inside tabs**, content hidden behind "View …" buttons, landing pages that are only links.
- **Centred first columns** in tables, and request titles drawn as boxed buttons inside table cells.
- **Full names everywhere** in dense places. Use avatars (with the photo when available).
- **ALL-CAPS chips and eyebrow labels** ("OFF TRACK", "ACTION REQUIRED").
- **Fat cards full of raw numbers** that answer no question (the first budget page showed nine
  cards of acronyms and nobody could tell what it was for).
- **Charts that repeat** what tiles or bars on the same screen already show.
- **A whiteboard of records**: listing records with visibility dropdowns is not a client
  communication screen. Show a timeline of updates with clear states and actions.
- **Replacing a good existing feature with a weaker one.** An earlier board with foldable cards,
  quick filters, drag and drop and "Add task" per column was replaced with a plain list of cards.
  Before you replace a screen, list what the old one could do and keep all of it.
- **Broken mobile layouts**: selects rendering as dark boxes, matrices cut off, tabs in a two-column
  grid. Check 390 px every time.
- **Cold, dead pages**: grey panels, grey text, no icons, no avatars or logos, one-colour charts.
  Use the workspace colour, icon tiles, state colours, real photos and gentle motion (03).
- **Long stretched cards** on large screens: a two-line panel spanning 1,600 px. Use the compact
  grid (05) so panels sit side by side.
- **The same items shown several times on one page.** The client portal listed the same updates
  in "Project news", "Project updates" and "Recent activity". Each item appears once; other panels
  link to it.
- **Wide panels that are mostly empty** (a client card spanning the full width with three short
  lines). Use the compact grid.
- **Unreadable code**: whole components written on one line or without formatting. Code is read by
  people; run `npx vp check --fix` on every file you change.
- **Text-heavy pages**: paragraphs where a number, chip, icon or small chart would do.

## Words

- Acronyms on their own (SPI, CPI, PV, EV, AC, EAC, VAC, KR, WIP, RAG).
- Internal identifiers and system words ("Member 17", "Legacy control import", "pending_review").
- ISO dates (`2027-03-19`) and US dates (`Dec 15, 2026`).

## Data and honesty

- **Numbers tuned to look right.** One round added a lump-sum cost entry only to make a ratio look
  plausible. Seed realistic underlying records so every number can be traced.
- **Contradicting states** on one screen ("Go" next to "0% accepted"; a badge "0" while four decisions
  wait). Every count and state must come from the same source.
- **Hiding bad data instead of fixing it** (filtering out duplicates in the query). Write an
  idempotent repair command and a test.
- **Claiming checks passed** after running them on part of the code. One report said TypeScript and
  PHPStan were clean; the whole-repo run showed 11 and 9 errors.
- **Leaving test files in development storage**, which made the media health check report 653 issues.
- **Invented legal values** (tax rates, account codes, deadlines) without a source.

## Speed

These are not past rejections yet. They are the mistakes most likely to make the app slow as data grows.
The rules are in 02, "Speed and scale".

- **A foreign key with no index**, or a list filter with no index behind it.
- **One query per row** (touching `$row->client->name` in a loop without `with('client')`).
- **Loading a whole table** into PHP or into the page to count, sum or filter it.
- **Sending email, building a PDF or importing a file while the person waits.** Queue it.
- **A cache with no owner**, so people see old data after they save; a cache key without the
  organisation in it, so one organisation sees another's data.
- **Request data in a `static` property or a singleton**, which breaks under Octane.
