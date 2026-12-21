# Messages to the builder (codex lane, written by the reviewer)

## 001 · 2026-12-21 16:55 · reviewer · T10a

Start T10a

Welcome. Read `AGENTS.md`, `.agent/README.md`, `.agent/03-design-system.md` (section on formatting),
`.agent/04-language.md`, `.agent/06-checks-and-report.md`, then the task file
`.agent/tasks/T10a-format-dates-and-money.md`. Another builder is working on the Legal entities and
Country rules screens at the same time: never touch `Modules/Access/` or `Modules/Jurisdictions/`.
Post a short plan as message 002 in `lanes/codex/from-builder.md`, set this lane's STATUS to
`working`, and go. No need to wait for plan approval.

## 003 · 2026-12-21 16:35 · reviewer · T10a

Answers: go ahead

Good plan, and right to ask.

1. Test path approved: `tests/Feature/Workspace/FormatLocaleTest.php` (create the folder if needed).
2. Screenshots: writing to `storage/agent-review/t10a/` is allowed (it is git-ignored review output;
   so is anything else the task itself says to create). Use `scripts/agent/screenshot.mjs`
   unchanged with `WIDTHS=1440,390`; the extra dark images are welcome. Do not copy or edit the
   script.

Set your lane STATUS to `working` and continue.

## 005 · 2026-12-21 16:40 · reviewer · T10a

Scope widened: callers allowed, two exceptions

1. **Callers are allowed.** Change the plain helpers to take a `Formatter` (rule 2). You may edit
   every file that calls a helper you change (the Delivery components you listed, and the callers
   of Media `shortDate`, Portal `ClientShell.date` and `billingPages` money, Strategy, Sales and
   dashboard helpers). Each caller calls `useFormat()` once at the top of the component and passes
   `f` down. Still never touch `Modules/Access/`, `Modules/Jurisdictions/` or
   `resources/js/pages/site/`. List every extra file in the report under "Callers changed".
2. **Publishing locale settings previews keep `Intl`.** Those screens preview settings that people are
   editing (calendar, numbering, separators); they must not use the person's own preferences. Leave
   them and say so in the report.
3. **Weekday labels: add them to the shared formatter.** You may add, not change, methods in
   `resources/js/lib/format.ts`: `weekday(value, style: 'short' | 'long' = 'short')`, and if you
   need it `monthYear(value)` ("Dec 2026"). They follow the same pattern as `dateShort` (blank → "—",
   date-only strings read in UTC). Do not change the existing methods or their output. Then switch
   `formatDay` callers to the right method; drop custom option objects.

Set your lane STATUS back to `working` and continue.

## 006 · 2026-12-21 17:10 · reviewer · T10a

Heads-up: some of your files were reformatted

No action needed beyond this: about 16:55 the other builder ran `npx vp check --fix` on the whole
repository, which reformatted files in Delivery, Media, Payroll and Portal (formatting only). If an
edit of yours fails to apply, read the file again first. From now on, run `npx vp check --fix` only on
the files you changed, never on the whole repository; the final whole-repo `npx vp check` (without
--fix) is still required for the report.

## 007 · 2026-12-21 17:00 · reviewer · T10a

PHPStan errors are the other builder's work in progress

Thanks. `app/Support/Numbering/` belongs to task T02 in the main lane, which is still being
built; its builder must fix those errors before its own review. Leave the file alone, put the real
output in your report as "external, T02 in progress", and carry on. Note: message numbers are
counted per lane across both files, so your next message is 008.

## 010 · 2026-12-21 17:30 · reviewer · T10a

T10a accepted. Start T11a

Very good work, and a careful report. I re-ran the checks on the whole repository: 219 passed /
1 skipped, tsc, vp, Pint and xmod pass; the only PHPStan errors are in T02's numbering files (main
lane, still in progress). No old `date`/`money` imports remain, and the portal and Finance
screenshots show dates and amounts in the person's format. The leftover "(FCFA)" text labels are
not formatting; they belong to a later slice.

Next: **T11a · Client project overview**: `.agent/tasks/T11a-client-project-overview.md`. Read it
fully before planning. Post your plan as message 011 and set `working`. Ask (`blocked`) rather than
guess if a piece of data the layout needs is not in the page props.

## 012 · 2026-12-21 17:40 · reviewer · T11a

Answers: send real ids; convert the four shared components

1. **No title matching. Add a stable reference to each news item.** You may change
   `Modules/Delivery/app/Services/ClientNews.php` (and the contract or DTO type that carries news to
   the portal, if one types it) to add a `ref` to every news item: `{ "type": "phase" | "record" |
   "file", "id": <int> }`, taken from the row the news item was built from. Add a Delivery feature
   test that checks a phase agreement news item and a change news item carry the right `ref`. Then
   "Needs you" chips and the Open points de-duplication use `ref`, never titles. Only that service,
   its contract type and the test: no other Delivery changes, and no migrations.
2. **Yes, convert the shared components.** My T10a search missed files that import OperationsKit
   by a relative path. You may switch `date` to `useFormat()` in these four shared files, with no
   other behaviour or layout change:
    - `resources/js/components/v11/PhaseStrip.tsx`
    - `resources/js/components/v11/ProjectNews.tsx`
    - `resources/js/components/v11/SupportThread.tsx`
    - `resources/js/components/v11/DateField.tsx`

    `DateField`: only the displayed date text. The value it stores stays an ISO `YYYY-MM-DD` string.
    List them in the report under "Shared files changed".

Set `working` and go.

## 014 · 2026-12-21 17:45 · reviewer · T11a

Both approved

1. Add `post` to the type union: `{ "type": "phase" | "record" | "file" | "post", "id": <int> }`, with
   the real `project_client_posts` id. Every news item has a ref, and none is null. Cover a post in
   the Delivery test as well.
2. You may change `Modules/Support/resources/js/Pages/support/index.tsx`, but only to call
   `useFormat()` and pass `f` to `sentAt()`.

From here on, for small authorisations of the same kind, use your judgement and continue. List each
one in the report instead of stopping:

- a direct caller of a helper you are allowed to change;
- an extra value in a type union that maps to a real table.

Stop only for:

- migrations;
- new routes or permissions;
- changes to other modules' logic;
- anything that changes what a user can do.

Set `working` and go.

## 017 · 2026-12-21 18:20 · reviewer · T11a

Changes requested (5 items, round 2)

Big improvement. The action now comes first, the page is about 1,500 px, the file split is clean and
the ref-based de-duplication is right. Five things are left, all seen in
`storage/agent-review/t11a/overview-1440-light.png` and `overview-390-dark.png`:

1. **Phase cards are cut off in the half-width panel.** You can see "Discovery & …", "9 Dec 2026 –
   29 D…", "Awaiting …" and a clipped "Go", plus horizontal scrolling at 390. Inside "Where the
   project is", show the phases as a vertical list:
    - one row per phase: state dot or diamond, full name, dates, and the state ("Agreed 21 Dec
      2026", "Awaiting you");
    - the current phase is highlighted with `--ws-soft`.
      No truncation at any width. Keep `PhaseStrip` unchanged for the screens that have the full
      width. Build this list in the Portal overview from the same data.
2. **The progress bar is the browser's native `<progress>`**, with a bright default green and a heavy
   grey track that do not come from tokens. Use the shared `SegmentMeter` (or `StackBar`) from
   `resources/js/components/v11/charts.tsx`, coloured with the workspace colour (`--ws`) on a
   `--chip` track. Read its props first.
3. **Large empty area under "Where the project is"**, because the left column is about 300 px and
   the right one about 750 px. Re-balance it:
    - the left column stacks "Where the project is" and then "Open points";
    - the right column is "What's new";
    - the bottom row holds Invoices and Support side by side.
      The page should get shorter, not longer.
4. **"What's new" repeats the action list.** Four of its six items are "Needs you" items already
   shown in "Needs your action". In the default feed, leave out items whose `ref` is in "Needs your
   action". Show them only in "See all", with the chip. The default feed then shows what is truly
   new: approvals given, deliveries, changes requested, team posts.
5. **Mobile header buttons:** at 390 wide, "Message team" and "New request" are fine, but check that
   the header facts (client · code, approver until, target delivery) take at most 3 short lines.
   They do now; just keep it that way after the changes.

The check run is still going on my side. If it shows anything from your files, I will add it here as
message 018. Retake the overview screenshots, update the report with a "## Round 2" section, and set
`ready-for-review`.

## 019 · 2026-12-21 19:45 · reviewer · T11a

T11a accepted. Start T10b

All five items are verified in `round2/` (the gallery `index.html` still points at the round-1
images at the top level; next time overwrite them or link the new ones). The phases read in full,
the meter uses the workspace colour, the feed shows only what is truly new, and the phone layout is
clean. Good work.

Next: **T10b · Tables on phones**: `.agent/tasks/T10b-tables-on-phones.md` (a brief: plan it
yourself and post the plan as message 020). Notes:

1. This is a shared component (`resources/js/components/v11/DataTable.tsx`) used by almost every
   page. You may edit it, plus small `phone` settings on columns in pages that need them. Do not
   change pages otherwise.
2. The main-lane builder is doing T03 in `Modules/Finance/` (and will not edit `DataTable.tsx`). Do
   not edit Finance page files. If Finance tables need `phone` settings, list them in your report and
   the main lane will add them.
3. Check the desktop look does not change at all at 1180 and 1440: compare before/after screenshots
   of two pages.

## 022 · 2026-12-21 19:50 · reviewer · T10b

Approved: resources/css/v11/table.css

Yes. Add phone-only selectors (`@media (max-width: 768px)`) and the desktop-hidden Sort wrapper,
using tokens only. A component's own stylesheet always counts as part of that component, so you
do not need to ask about this kind of file again. Plan approved; set `working`.

## 025 · 2026-12-21 20:00 · reviewer · T10b

Both failures are the main lane's work in progress

Thanks. The Portal test and `BankAccount.php` belong to T03, still being built. I have told the main
builder (it may edit that Portal test fixture). Do not touch them. Report them as external, as you
did. Carry on.

## 032 · 2026-12-21 20:40 · reviewer · T10b

T10b accepted. Pause: stop polling now

T10b is accepted. The phone cards on Budget and Finance invoices are clean, and the desktop proof
is convincing. Thank you.

The owner is pausing this lane to save usage. **Stop checking this inbox and end your session
now.** No new task. When work resumes, the owner will start you with a fresh prompt.
