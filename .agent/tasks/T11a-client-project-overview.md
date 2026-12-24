# T11a · Client project overview: each thing once, the action first

Lane: `board/lanes/codex/`. First slice of T11 (client spaces and portal). Front end only.

## Why

The client portal project page is where a client (for example Dr. Yao Kodjo of Lomé Academy
Group) sees their project. Today the overview shows the same items up to four times:

- "Add a training session" appears in "Needs your action", as a "Project news" card, in
  "Project updates" with its own Approve button, and in "Recent activity".
- Phase agreements appear in "Needs your action", as news cards and in "Phases & gates".
- Files appear in "Needs your action", news cards, "Recent activity" and "Ready for review".

The client cannot tell what is new, what needs them, or where to click. The page is also very long:
about 2,400 px at 1440 wide. `Modules/Portal/resources/js/Pages/portal/project.tsx` is 1,215 lines,
three times the limit in `02-architecture.md`.

See the current state: `storage/agent-review/t10a/client/portal-project-1440-light.png`.

## Target layout of the overview (`view === 'summary'`)

Read `05-screen-patterns.md` (navigation depth, "Show, don't write", Pattern B overview bento,
compact grid) and the "A living workspace" part of `03-design-system.md` first. The page uses
`data-workspace="clients"`.

1. **Header (keep as it is):** project name, client, code, approver until, target delivery,
   "Message team" and "New request".
2. **Needs your action (the only place where the client approves anything).**
    - One row per item: icon tile, title, kind ("Phase agreement", "File to review", "Change to
      approve"), due date if there is one, and one button.
    - Phase agreements and changes open their approve / request-changes form **inline**, under the
      row: one open at a time, with the comment box and the two buttons that exist today. Files go
      to the file review as today.
    - When there is nothing: one quiet line, "You're up to date", with a check icon.
3. **Row of two (compact grid, side by side at 1180 and wider, stacked below):**
    - **Where the project is.** Merge "Phases & gates" and "Delivery progress" into one panel:
        - the phase strip (`PhaseStrip`);
        - one progress line ("2 of 11 tasks complete · 18%");
        - the project lead with "Message team".
          The approve form leaves this panel; it lives only in "Needs your action".
    - **What's new.** One feed built from the project news. Do not also show "Recent activity" or
      "Project updates":
        - newest first, at most 6 items;
        - "See all" opens the full feed, a `view=news` URL state or an expanding list;
        - each item: avatar, who, when, kind, title, one quiet line;
        - status chips only where they add meaning ("Changes requested", "Approved");
        - items that are also in "Needs your action" show a small "Needs you" chip, and their button
          scrolls to that row; never a second approve button.
4. **Row of three (compact cards):**
    - **Open points:** risks, issues and decisions as a short read-only list (kind chip, title, one
      line).
    - **Invoices:** the summary as today.
    - **Support:** the open count and the latest request, as today.
5. **Remove** the separate "Project updates" panel, "Recent activity" panel and "Ready for review"
   panel: their content is now in 2, 3 and 4.

Target: at 1440 wide, with the Lomé Academy demo data, the whole overview fits in about 1,500 px.
Nothing is shown twice.

## How to build it

- Split `project.tsx` so that no file is over about 400 lines. Put the overview pieces in
  `Modules/Portal/resources/js/Components/overview/`:
    - `NeedsAction.tsx`
    - `ProjectProgress.tsx`
    - `WhatsNew.tsx`
    - `OpenPoints.tsx`

    Move the existing files, messages, support and invoices views into their own components too.
    Do not change what they do.

- Use only the shared components in `resources/js/components/design-system/`: `Panel`, `Button`,
  `StatusChip`, `PersonAvatar`, `PhaseStrip`, `ProjectNews` if it fits the feed, and icon tiles. No
  new button or card styles. CSS goes in `Modules/Portal/resources/js/Components/project-gates.css` or
  a new file next to the components, with tokens only (`python3 scripts/agent/tokenize.py` must
  print `TOTAL {}`).
- Dates and money through `useFormat()` (task T10a, done).
- **No backend changes.** All the data is already in the page props (`updates`, `files`, `invoices`,
  tickets). If something really is missing, set `blocked` and ask.
- Keep every existing action working:
    - approve and request changes for phases and for changes;
    - review a file;
    - new support request;
    - message the team.

    The tests in `Modules/Portal/tests/Feature/` and `Modules/Delivery/tests/` must still pass.

- Files you may change: `Modules/Portal/resources/js/**`, plus new tests in `Modules/Portal/tests/`.
  Nothing else. In particular, not `resources/js/components/design-system/` (ask first), not
  `Modules/Access/`, and not `Modules/Jurisdictions/`.

## Screenshots

Use `LOGIN=client`, as in `01-project.md`, into `storage/agent-review/t11a/`:

- the project overview, the files view and the invoices view;
- 1440, 1180 and 390 wide, light and dark.

Check them yourself: nothing shown twice, the action first, no overlap, and the page length.

## Checks and report

- Run all checks from `06` on the whole repository.
- No migrations, so skip the fresh install and migrate, and say so.
- Write the report to `lanes/codex/reports/T11a.md`.
- Post "Ready for review" in your lane and set `ready-for-review`.
