# T10b · Tables on phones: stacked cards in the shared DataTable (brief)

Lane: codex (after T11a). Shared component work. The reviewer expands this brief into steps when the
task is next.

## Why

`03-design-system.md` says that on phones (768 px wide or less) long tables become a stacked card
list. The shared `resources/js/components/design-system/DataTable.tsx` has no such mode. On every page
(Finance, People, Budget, Numbering, Legal entities) tables scroll sideways at 390 wide, and chips
and numbers get clipped.

## What to build

- In `DataTable`, at 768 px or less, render each row as a card:
    - the first column is the card title;
    - up to 3 more columns as label / value pairs. Choose them with a new optional
      `DataColumn.phone?: 'title' | 'meta' | 'hide'`, with sensible defaults when it is not set;
    - the row menu sits top-right.
- Selection, row click, the detail panel, sorting (through a small "Sort" control), filters,
  search, CSV and paging all keep working.
- Server mode (`serverState`) is unchanged.
- No page changes are needed for the default to look right. Pages can tune it with `phone`.
- Tests: a TypeScript-level check through `tsc`. Screenshots at 390 of at least Finance invoices,
  People, Delivery budget, Numbering and Legal entities, light and dark.

## Done when

No table on those pages scrolls sideways at 390. All checks pass on the whole repository.
