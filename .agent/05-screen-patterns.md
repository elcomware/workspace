# 05 · Screen patterns

Build every screen from these patterns. Reference implementations exist; open them and copy their
structure: `Modules/Strategy/resources/js/Pages/strategy/index.tsx` (workspace with inner sidebar) and
`resources/js/pages/dashboard/` (dashboard bento).

## Navigation depth

- The important information is visible **on arrival, with zero clicks**.
- Any section of a workspace is **one click** away (inner sidebar).
- Any record is at most **two clicks** away (section, then record). Records open in a side panel
  (`SplitPane`), never a separate page that loses the list.
- No tabs inside tabs. No accordions or "View more" buttons that hide primary content. No landing
  screen that only contains links.

**Single-source navigation (owner, 22 Dec 2026):** From Direction through Settings, the main shell
owns peer workspace destinations and each destination has one canonical menu entry. If an area is
promoted to the main sidebar, remove its repeated inner menu item. A workspace shell contains only
its own contextual views, record actions, filters, menus and switchers. Do not keep an empty rail.
A selected project or strategic plan may have genuine subordinate views; keep those. A record-level
link to an associated item, a back action, or a contextual switcher is not a second peer menu.
Common destinations must be reachable in at most three clicks or taps, including on phones.
Verify the active route, retained context and access rules in the actual browser, not only in code.

## Show, don't write

Pages are **not text-heavy**. Prefer, in this order: a number with a word, a chip, an icon tile, an
avatar, a small chart or progress bar, then a sentence. A panel has at most one line of description.
Explanations appear **only where people need them**: next to a computed figure, a chart or an
analysis ("What does this mean?" as a `HelpTip`, or one plain sentence under the chart saying what
it shows and what to do). Forms show help text only for fields people get wrong.

## Compact grid: no stretched cards on large screens

A panel is as wide as its content needs. On large screens short panels **never stretch across the
whole width**: place them side by side so one ends on the left and another starts on the right.

```css
/* the default grid for overview and detail pages */
.x-grid {
    display: grid;
    gap: 1rem;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr));
    grid-auto-flow: dense;
    align-items: start;
}
.x-grid > .is-wide {
    grid-column: span 2;
} /* a chart or a short table */
.x-grid > .is-full {
    grid-column: 1 / -1;
} /* only for the cases listed below */
```

- Full width is allowed only for: data tables, boards, timelines and Gantt charts, calendars,
  financial statements and documents, and charts whose x-axis is time over many periods.
- Forms are at most about 40rem wide, never full width.
- Below 768 px everything stacks in one column, tables become card lists (see 03).
- Panels align to the top of their row (`align-items: start`); no panel stretches its height to
  match a taller neighbour, and no panel is left mostly empty.

## Pattern A · Workspace with inner sidebar

Used by any area with several sections (Delivery project, Strategy, Finance, Governance…).

```
┌ main app sidebar ┐┌ WorkspaceNav (208 px, collapsible) ┐┌ content ────────────────────────────┐
│ Dashboard        ││ [switcher: entity / project / plan]││ Header row (≈48 px): title · state  │
│ …                ││ Overview                     (3)   ││ chips · primary action on the right │
│ Finance  ◀ active││ Banking & cash                     │├─────────────────────────────────────┤
│ …                ││ Sales invoices               (5)   ││ Toolbar row: sub-view switch,       │
│                  ││ …                                  ││ search, filters, secondary actions  │
│                  ││ ─ footer: Settings                 │├─────────────────────────────────────┤
│                  ││                                    ││ Section body (panels, table…)       │
└──────────────────┘└────────────────────────────────────┘└─────────────────────────────────────┘
```

- `WorkspaceNav` from `resources/js/components/design-system/WorkspaceNav.tsx`: `items` with `label`, `href`,
  `icon`, `active`, `count` (a count badge only when the number needs attention); `footer` for
  Settings; `switcher` when the workspace has several records of the top level (projects, legal
  entities, plans).
- Header: ONE row. No breadcrumb row, no second description row.
- Toolbar: ONE row. Sub-views (List / Board / Calendar…) are a `Segmented` control here.
- The section, sub-view and selected record are in the URL (`?section=…&view=…&open=…`).
- At 1440×900 the first content panel starts no lower than 120 px from the top of the window.
- Below 1180 px the inner sidebar collapses to icons; at ≤ 768 px it becomes a horizontal scrolling
  strip under the header.

## Pattern B · Overview (first section of a workspace)

A bento grid like the staff dashboard:

1. A row of 3–4 `KpiTile`s: the numbers that matter, each with a word of meaning.
2. "Needs your attention": the items that are late, blocked, waiting for this user, each with its
   action button.
3. One or two charts that answer a real question (cash over time, spending vs budget). Never a chart
   that repeats the tiles.
4. Recent activity in plain sentences with `PersonChip`.

No long empty cards; panels size to their content; two columns on wide screens, one on phones.

## Pattern C · List with side panel

`DataTable` on the left, `SplitPane` details on the right when a row is opened.

- The panel has: a header (name as `InlineText`, `StatusChip`, owner `PersonAvatar`, main action),
  then sections with consistent spacing: Details · related items · Files (`MediaPicker`) · Activity
  (comments and history in one timeline).
- Fields save inline (`saveWithUndo`) with a toast. No giant "Save" button at the end of a long form.
- Long lists use DataTable server mode (pagination, sort and filter on the server).

## Pattern D · Create / edit dialog

For creating a record with several required fields: a dialog with a short title ("New invoice"),
fields in one column, labels above fields, the primary button bottom right named after the action
("Create invoice"), a ghost "Cancel" next to it. Multi-step creation (a wizard) shows the steps at the
top and allows going back.

## Pattern E · Documents and statements (reports to read or print)

Financial statements, reports and letters:

- A toolbar row with the parameters (entity, period or date "as at", comparison period, language)
  and actions (Export PDF, Export Excel, Print).
- The document itself in a clean, printable layout (`Panel` with generous spacing), numbers
  right-aligned in columns, totals in bold with a top rule, negative values in parentheses.
- Every number that comes from the books can be clicked to see the entries behind it (drill-down
  into the general ledger in a side panel).

## Pattern F · Empty, loading and error states

- Empty: one sentence saying what will appear here, one sentence saying how, the primary button.
- Loading: skeleton blocks in the shape of the content; no spinners in the middle of empty space.
- Error: what went wrong in plain words, what to do, a "Try again" button.

## Responsive and themes

Every screen is checked at 1440, 1180 and 390 px wide, light and dark. Nothing may overflow the
window horizontally except inside an intentionally scrollable area that shows it can scroll.
