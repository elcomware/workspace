# Elcomware Workspace — premium interface direction

Approved by the owner on 22 December 2026 after reviewing three raster concepts: Dashboard, Finance overview, and People directory. The images express the intended hierarchy and patterns; their illustrative portraits, chart numbers and sample text are not production data or a requirement to copy pixels. The existing Elcomware identity, business workflows, and `.agent/03-design-system.md` remain canonical.

## Identity and materials

Elcomware is a professional business workspace for people operating finance, delivery, sales, people, publishing and governance. The signature is **quiet chiselled paper with precise gold controls**, functional workspace-specific colour and real human identity. Not a generic SaaS theme.

- Keep the geometric EW interlock and existing Inter UI typography; Montserrat remains the brand face. Use an explicit hierarchy: strong page headline, medium panel title, normal body, quiet metadata. Do not alternate decorative serif/sans headings between screens simply because a concept image did.
- Official Antique Gold `#D4A853` is the single primary action fill; Burnished Bronze `#9E7328` is a depth/edge accent, not a broad muddy brown panel. Obsidian `#12161F` provides contrasting action text. Titanium Silver and Brushed Steel are supporting brand colours. Use the existing brand variables, not substitute golds.
- Keep warm paper light mode, with a lighter neutral menu and distinct paper panels; keep the existing dark mode. Colour must carry actual meaning. Workspace-specific tones remain defined in the palette (finance forest green, people raspberry, etc.); use them in icon tiles, charts, local accents and selected contextual controls.
- The cut is subtle: raised panels and controls, recessed selected controls, fine rules inside tables/forms. Avoid double separator lines between every navigation subsection, heavily shaded rectangles, oversized corner radii, unnecessary gradients, and a sea of identical grey panels.
- Use Lucide/established app icons at a consistent weight. Use actual media-managed avatars/client logos where available; fall back to initials. Never fabricate photos or identities. Store no generated raster UI as an app asset.

## Shared shell, interaction and hierarchy

1. The global shell owns workspace peers once: Direction through Settings. Expanded groups reveal peers, contextual tools live inside the active workspace, and a user reaches a destination in at most three clicks/taps. Do not reintroduce duplicate local nav or a second workspace sidebar.
2. Top bar: compact work context, global search, alerts, identity/account. Page title describes the active job, one primary action in each bounded area, metadata beneath or beside it. Use semantic headings, readable long labels and compact help tips instead of paragraphs.
3. Put the first useful task above decorative summaries. Show relevant counts, status, date, owner, next action and links, not invented metrics. Reduce vertical dead space only by adding useful content, never filler.
4. Use the same conceptual grammar for all records: search/filter/sort, a visible active selection, useful details when selected, contextual actions, predictable save/cancel/confirmation and empty/loading/error states. Preserve all current access control, finance/publishing states and translations.
5. Desktop can use a split or details inspector when that aids a task (e.g. People directory); on phone it becomes a stacked or separately opening detail. Keep keyboard access, focus-visible contrast, 200% zoom, reduced motion, EN/FR, light/dark and no viewport overflow.

## Screen archetypes

- **Overview:** one headline and compact KPI band; action queue or decision first, secondary insights beside or below; chart with units and meaningful legend; recent records as structured table. Dashboard, Finance, Strategy, Sales, Operations, Performance, Reporting.
- **Directory / register:** search, filter, sort, record count; table/list switch only where both views work; initials or real avatars/logos, summary of selected record; no invented rows or repeated labels. People, Contacts, annual leave, payroll, legal entities, media, invoices, journals, reports.
- **Editor / workbench:** honest canvas/preview, outline and inspector when useful; compact contextual controls and status, persistent workflow actions; preserve draft/publish, locale, permissions and recovery. Publishing, documents, delivery planning, menus, locales.
- **Inbox / queue:** actionable status and owner, meaningful grouping, selected conversation/detail, explicit waiting vs done, real completion signals. Support, communications, onboarding and client spaces.
- **Settings:** grouped concise forms with meaningful labels, examples, help tips, safe save/error/disabled states and distinct destructive actions; no duplicate peers or excessive summaries.

## Implementation checklist

- Roll out global shell tokens and panel/controls before screen-local features. Verify first against real dashboard, Finance, People and public site regression at desktop and phone, then sample every peer; preserve dark theme and existing font size controls.
- Dashboard: action-first priorities, compact strategy progress, clear metadata and meaningful ownership; retain real task editor, chart values, route links and roles.
- Finance: entity/fiscal context, readable amounts, actionable overdue/inbox panel and structured posted transactions. Never invent ageing totals, financial data or new actions.
- People: directory with real avatars and selected member detail, concise department/location information derived from current data; preserve role-sensitive access, row actions and phone workflow.
- Repeat proven archetypes across remaining workspaces; keep per-screen evidence and explicit outstanding limitations. Do not generate a raster for every page as a substitute for actual browser verification.

## Acceptance

Each implementation slice must pass the repository-wide checks and exact hosted CI, independent review, actual fresh synthetic desktop and phone workflows and relevant English/French and contrast/focus checks. Capture before/after screenshots; inspect the result at genuine size. No regression to permissions, saving, numeric formats, responsive layout, route accessibility or existing functionality. No new dependency or backend functionality solely to imitate a picture.

## Colour refinement and Document Studio

Owner follow-up, 22 December: introduce brighter purposeful accent colours where they help scanning and feedback, while keeping the official gold action colour and light/dark contrast. Increase colour in small workspace markers, icon tiles, chart series and meaningful selection/status states rather than broad saturated backgrounds. Validate colour contrast and never make status discernible by colour alone.

Treat Document Studio as both an application workbench and a document design system. Audit every real document family/template, not just the surrounding editor. Preserve actual data bindings, document versions, legal/accounting values, template choice and editable content. Use mature hierarchy, branded letterheads, intentional typography, restrained rules and colour, clean tables, and page-aware print layouts. Verify each supported template in composition, preview, generated print/PDF, EN/FR and long/multi-page data, with explicit limitations recorded. Do not replace editable content with raster images.

Owner correction after the first actual Finance proof: no coloured vertical edge bars for selected navigation items or overdue attention rows. A chiselled pressed recess, tinted fill and readable status text are enough. Keep the header, brand rail and surrounding light surfaces in coordinated cream rather than near white. Apply these corrections without changing unrelated structure or data.

## Living provider identity and purposeful colour (22 December owner follow-up)

Keep the product's own Elcomware brand, quiet cream and gold actions, but let every actual workspace show its function through selective, accessible icon colour, charts, real avatars and state-aware accents. External service names use an authentic permitted provider asset wherever the specific integration and usage guidelines allow; prefer official SVG, otherwise original high-resolution PNG. Keep provider colours and proportions unchanged; adjacent readable name and setup/planned status, never a copied provider identity as our own. For restricted or non-specific marks, use a distinct functional coloured glyph and text, not a generated logo pretending to be official; do not imply partnerships or live connections. Keep compact selector and content-height detail instead of full-height empty frames. Apply existing workspace palettes to business glyphs and small status tiles; the primary action remains gold, actual urgent/negative information uses meaningful state colour plus text. No decorative coloured bars, unnecessary whitespace or mutation of data/workflows.

## Direction review refinements (24 December)

Use a breadcrumb as the visible page identity where it already names the current workspace; retain a semantic heading for assistive technology, but do not repeat a large visible title above compact work areas. Place the small page actions on the same row. Use the shared `TabList` for real tabs, with the selected tab joining its content panel for workspace views; do not use separated pill buttons as a substitute. Preserve link navigation, keyboard access and existing controls. The main staff sidebar uses quiet chiselled separators between named main groups and a small logical inset for their child destinations, without a coloured selection edge or extra inset in the collapsed icon rail. Use actual parent-child relationships in business-unit trees; the predefined demo departments are peers under the organisation rather than children of Direction.

All first-level menu overview pages follow the accepted Direction composition: compact breadcrumb/context and one primary action, attached shared tabs where multiple views exist, aligned summary/action rows, real data, and a clear lower hierarchy without large label duplication. Existing overview-specific functional controls remain; migrate legacy composition during each page's actual visual review, not by copying sample data. Card title bands are a shared design-system feature: a gentle workspace/state tint flows from the icon across the heading, while title text stays high-contrast, the body remains cream/dark paper and controls keep their own styles. Use distinct icons for a parent group and its leaf destinations (Direction uses a compass; Strategy uses a target).

The approved Strategy tab frame is the universal reference for **real view tabs**. Use the shared `TabList` immediately followed by its associated `tabpanel` inside the same `ew-tab-frame`; the selected tab touches the panel and its cards/forms/tables live inside that panel. Nested editor/settings tabs follow the same rule. Keep filters and display toggles distinct; do not wrap them as view tabs. The Dashboard director desk uses compact 2 × 2 summary cards alongside the priority queue, with Strategy beneath the cards and Portfolio/Delivery aligned in a shared lower row. Retain the real priority queue and chart links rather than inventing content to fill space.

### Shared resize handle

Owner-approved Initiatives reference, 24 December: every actual draggable split divider and preview size handle uses a compact three-dot grip on a slim chiselled rail. The visual grip is not the hit target; keep the original full drag area, focus indication, keyboard sizing, double-click reset, persistence and narrow-screen stacking. Reuse the shared ResizeGrip for both orientations; do not change progress-meter or reorder-handle semantics.

### Fidelity to approved workspace references

Owner review, 24 December: the approved raster compositions are the reference for the actual **tab content**: match control positions, density, card and chart proportions, icon family, purposeful colour and visual hierarchy closely enough to recognize the same design. Keep the chiselled cut, existing attached tab shell, real records, permissions and responsive behaviour. Never substitute illustrative values, identities or fabricated links. Prefer shared controls and opt-in chart variants over screen-local copies; compare actual browser captures with the approved reference before claiming visual completion. A clean build or lack of horizontal overflow alone is not visual acceptance.

### Shared content-language control (25 December owner approval)

The Offers & pricing detail reference establishes the standard for every multilingual content editor (CMS records, offer/catalogue entries, page builder, menu/content editors, and any future multilingual workbench). In the compact panel heading, keep the content title on the left and a labelled **Editing language** dropdown, supported language count, and small translation-completion meter with a numeric percentage on the right. Use the actual configured locale registry, localized language names and locale codes (e.g. English (EN)); do not hard-code a separate button/tab per locale. The control must scale to additional configured locales, with keyboard selection and a responsive wrapping layout. Short, explicit labels must remain readable in EN/FR and future locales.

Reuse one shared component; editing language changes the content locale, not the signed-in user's interface language. Preserve unsaved changes, fallback behavior and per-locale draft/publish permissions; do not present unavailable locales or fabricated translations. Calculate completion from real translatable required fields and configured locales, keep unknown/missing translation state distinct from completed, and provide an accessible summary of what is missing. Never display illustrative counts or 100% unless the actual record supports it. Preview panels have an independent **Language** dropdown and retain their real draft/live source control, so reviewing another translation cannot silently change the editing locale. Use the existing chiselled control, semantic colour plus text, no oversized cards, no duplicated labels, and keep desktop/mobile and light/dark verification. Global account language and regional settings retain the same scalable dropdown visual grammar but do not show a content-translation completion meter.
