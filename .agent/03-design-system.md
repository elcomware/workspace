# 03 · Design system

The app has one look: warm, calm, dense but readable, with **chiselled** surfaces (panels look
slightly raised, pressed buttons and inputs look slightly carved in). Light and dark themes both work.
You never pick colours, sizes or radii yourself: you use tokens and shared components.

## Tokens (the only values you may use in CSS)

| Kind           | Tokens                                                                                                                        | Never write                             |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------- | --------------------------------------- |
| Font size      | `--fs-2xs` `--fs-xs` `--fs-sm` `--fs-md` `--fs-lg` `--fs-xl` `--fs-2xl` `--fs-3xl`                                            | `font-size: 13px`, `0.8rem`             |
| Radius         | `--r-xs` `--r-sm` `--r-md` `--r-lg` `--r-pill`                                                                                | `border-radius: 6px`                    |
| Control height | `--control-h` `--control-h-sm`                                                                                                | fixed px heights on inputs/buttons      |
| Text colour    | `--ink` (main), `--quiet` (secondary)                                                                                         | `#333`, `gray`, Tailwind colour classes |
| Surfaces       | `--canvas` (page background), `--surface` (panels), `--chip` (chips, subtle fills)                                            | `white`, `#fff`, `bg-gray-100`          |
| Accent         | `--accent` (primary action, selected state)                                                                                   | any other brand colour                  |
| Meaning        | `--success` (good), `--danger` (real problems and irreversible actions only), `--chart-1`, `--chart-2` (charts)               | red for decoration, green for "nice"    |
| Lines          | `--rule` (only inside tables and form controls)                                                                               | bare 1px lines to separate sections     |
| Chiselled cuts | `--cut-frame` (raised panel, button), `--cut-pressed` (active/pressed/selected), `--cut-well` (inputs, wells, recessed areas) | your own `box-shadow` recipes           |

Defined in `resources/css/design-system/tokens.css`, `cuts.css`, `shell-refine.css`, `suite.css`.
After editing any CSS file run `python3 scripts/agent/tokenize.py <file.css>`; it must print `TOTAL {}`.
Separate sections with spacing and panels, not with lines.

## Shared components (use these; never rebuild them)

All in `resources/js/components/design-system/`. Read the comment at the top of each file for its API.

| Need                                             | Use                                                                                                                               | Notes                                                                                                                                                                        |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Any button                                       | `Button` (`variant`: primary, secondary, ghost, danger, icon; `size`: sm, md; `loading`)                                          | One primary button per area. Danger only for irreversible actions                                                                                                            |
| Any card, panel or box                           | `Panel` (`title`, `description`, `actions`, `footer`)                                                                             | No hand-made cards                                                                                                                                                           |
| A person (owner, assignee, author)               | `PersonAvatar`, `PersonChip`                                                                                                      | Shows the photo when the person has one, initials otherwise; the full name is in the tooltip. Pass the membership `id`; the people directory is already loaded once per page |
| Pick one value from a list                       | `Combobox`, `MemberPicker` (in `Controls.tsx`)                                                                                    | **Never a native `<select>`**                                                                                                                                                |
| A state (Open, Done, Approved…)                  | `StatusChip` (in `Controls.tsx`)                                                                                                  | Clicking it opens a menu of allowed states                                                                                                                                   |
| Edit text in place                               | `InlineText`                                                                                                                      | Save on blur/Enter with `saveWithUndo`                                                                                                                                       |
| A date                                           | `DateField`                                                                                                                       | Displays with the user's locale                                                                                                                                              |
| A table                                          | `DataTable` (server mode for long lists), `RowMenu` for row actions                                                               | See table rules below                                                                                                                                                        |
| Section navigation inside a workspace            | `WorkspaceNav`, `SectionAction`                                                                                                   | The inner sidebar (see 05)                                                                                                                                                   |
| List + details side by side                      | `SplitPane`                                                                                                                       | Details open on the right; never a new page                                                                                                                                  |
| Explain a term                                   | `HelpTip`                                                                                                                         | One short sentence                                                                                                                                                           |
| Numbers and charts                               | `KpiTile`, `Ring`, `StackBar`, `SegmentMeter`, `Chart`, `Legend`, `Segmented` (in `charts.tsx`), `HeatMap`, `Gantt`, `PhaseStrip` | Hand-built SVG, colours from tokens                                                                                                                                          |
| Trees                                            | `CollapsibleTree`                                                                                                                 | Chart of accounts, org structures                                                                                                                                            |
| Files and images                                 | `MediaPicker`                                                                                                                     | Never a raw file input                                                                                                                                                       |
| Rich text                                        | `RichEditor`                                                                                                                      |                                                                                                                                                                              |
| A conversation with a client (support, messages) | `SupportThread`                                                                                                                   | Bubbles, team notes, saved replies, attachments                                                                                                                              |
| Updates posted to a client                       | `ProjectNews`                                                                                                                     | Timeline cards with state chips                                                                                                                                              |
| Icons                                            | `lucide-react`, names listed in `actionIcons.ts`                                                                                  | Same icon for the same action everywhere                                                                                                                                     |

If a component you need does not exist: build it once in `resources/js/components/design-system/`, with a
one-line API comment at the top, tokens only, then use it. Never build it inside a module.

## Formatting values

Use `useFormat()` from `resources/js/lib/format.ts` for every date, time, money amount, number and
percentage on screen:

```tsx
const f = useFormat();
f.date(row.due); // "21 Dec 2026" in the user's locale
f.money(row.amount); // "14 500 000 F CFA" in the organisation's currency
f.percent(0.14); // "14%"
```

`date()` and `money()` in `OperationsKit.tsx` are **deprecated**: they ignore the user's chosen
regional format and always add "FCFA" even for other currencies. Do not use them in new code; when
you touch a file that uses them, switch it to `useFormat()`.

Never show ISO dates (`2027-03-19`), US dates (`Dec 15, 2026`), raw decimals (`14500000.0000`) or
currency codes glued to numbers by hand.

## Tables

- First column and all text columns **left-aligned**. Numbers and money **right-aligned**. Chips and
  avatars left-aligned. Never centre a column.
- The first column is the record's name, shown as plain text (a link style when it opens a panel),
  never as a button-looking box.
- People columns show `PersonAvatar` (or `PersonChip` with first name), not full names.
- Toolbar (search, filters, columns, export) stays on one row.
- Row actions go in a `RowMenu` (⋮), not a row of buttons.
- On phones (≤ 768 px) long tables switch to a stacked card list; do not let chips clip.

## Typography and words on screen

- Sentence case everywhere ("Needs a decision", not "NEEDS A DECISION" or "Needs A Decision").
  No `text-transform: uppercase`.
- Page and panel titles use the shared heading styles of `Panel` and the workspace header. Do not set
  your own heading sizes.
- See [04-language.md](04-language.md) for wording.

## Colour meaning

| Situation                                              | Look                                         |
| ------------------------------------------------------ | -------------------------------------------- |
| Normal, neutral information                            | `--ink` / `--quiet` on `--surface`           |
| Selected, active, primary action                       | `--accent` with `--cut-pressed`              |
| Good / on track / paid                                 | `--success` dot or text                      |
| Needs attention soon                                   | `--accent` dot with a word ("Due in 3 days") |
| A real problem (overdue, blocked, failed, over budget) | `--danger` dot or text plus a word           |
| Destructive button                                     | `Button variant="danger"`                    |

Always pair colour with a word or icon; never colour alone.

## A living workspace (colour, imagery, motion)

The owner's words: the workspace must feel **alive, colourful, energetic and mature**, never cold and
grey. Colour carries meaning and identity; it is rich but calm (no neon, no rainbow on one panel).

**Workspace colours** (`resources/css/design-system/palette.css`). Each area has its own mature colour; put
`data-workspace="<name>"` on the workspace root and use `var(--ws)`, `var(--ws-soft)`,
`var(--ws-softer)`, `var(--ws-line)` inside it:

| data-workspace | Colour       | Areas                                     |
| -------------- | ------------ | ----------------------------------------- |
| `direction`    | indigo       | Strategy, legal entities, reports         |
| `sales`        | terracotta   | Pipeline, accounts, proposals, pricing    |
| `marketing`    | plum         | Campaigns, website                        |
| `delivery`     | teal         | Projects, portfolio                       |
| `operations`   | ochre        | Process health, procurement               |
| `finance`      | forest green | Finance, banking, tax                     |
| `people`       | raspberry    | Team, hiring, performance, payroll        |
| `publishing`   | azure        | Documents, media, CMS                     |
| `governance`   | violet       | Compliance, data protection, policies     |
| `clients`      | brand gold   | Client spaces, support, the client portal |

Where the workspace colour appears (and only here, so it stays calm):

- the active item and the icon tiles in the inner sidebar (`WorkspaceNav`);
- a thin accent on the workspace header and the selected tab or segment;
- **icon tiles**: every `KpiTile`, panel title and list item type gets an icon in a tinted tile
  (`<span className="v-icon-tile"><Icon size={18} /></span>`; add `tone-success`, `tone-warning`,
  `tone-danger` or `tone-info` when the icon means a state);
- the first series of charts (other series use `--chart-2…5`, all five exist in both themes);
- soft tinted backgrounds (`--ws-softer`) for a highlighted panel such as "Needs your attention"; shared card heading bands use a subtle workspace/state tint derived from the title icon, not a saturated card body.

**State colours**: `--success`, `--warning`, `--danger`, `--info`. Chips for states use a soft tint
of their colour as background and the strong colour for the dot and text. Every chip also has a word.

**Imagery**: real photos and logos make pages human.

- People: always `PersonAvatar` with the person's photo when available.
- Clients and suppliers: their logo (from the media library) next to their name in headers and lists.
- Workspace overviews and empty states may use a real photo or brand illustration from the media
  library through a media slot (`/media/slot/<key>`, see `resources/js/lib/media-slots.ts`); never
  a hotlinked image, never stock clip-art, never an emoji as an illustration.
- Client spaces show the client's logo and the project's cover image.

**Motion**: small and purposeful. Panels and new rows fade in (`className="v-enter"`), numbers in
`KpiTile` count up, charts draw in, hover gives a slight lift (`--cut-frame` stronger), state
changes animate the chip colour. 150–250 ms, ease-out. Everything respects
`prefers-reduced-motion` (palette.css already does for `v-enter`).

**Not lively**: a page of grey panels with grey text and one gold button; tables with no icons,
avatars or colour; tiles with only a number; charts in one colour; empty white areas.

## Dark mode

Every screen is checked in light and dark. If you used tokens only, dark mode works by itself. If
something looks wrong in dark mode, you used a literal colour: replace it with a token.
