# Workspace premium rollout plan

Goal: adapt the owner-approved Dashboard, Finance and People concepts into the actual application and use the same patterns across every workspace. Reference: root `DESIGN.md`, existing `.agent/03-design-system.md`, the three raster concepts, actual 49-destination screenshot crawl.

## Slices

1. Shared shell and materials: align the neutral palette, chiselled cuts, active navigation, hierarchy, focus and responsive behaviour. The root shell must own all global peers once. Check desktop/mobile in English and French and light/dark; no public-site style bleed.
2. Dashboard: clear daily action hierarchy, real role/task avatars and actionable priority records; strategy and delivery summary; preserve existing MY work and task edit flows.
3. Finance: retain entity/fiscal controls, journal and payment workflows, use clear KPI layout and actionable summary, structured recent records and accessible financial charts.
4. People: real avatar-based directory and selected-record context, permission-safe detail actions, team insights only from existing data and mobile detail flow.
5. Delivery/Direction/Sales/Marketing/Operations/Publishing/Settings: use the corresponding archetypes from `DESIGN.md`; audit shared primitives first, avoid duplicate nav, consolidate redundant UI and verify real workflow. Each family gets its own scoped PR or substep, not a bulk rewrite.
6. Repeat the full workspace render crawl and targeted role, keyboard, EN/FR, mobile/dark, form and error-state workflows. Record every remaining exception in the board. Existing T14 performance, security and production work continues in separate slices.

## Verification

Use existing shared components and tokens; no hard-coded one-off styles or fake values. Check all local and hosted gates, before/after actual screenshots, data/state and permissions, three-click reachability and unchanged public site. A raster reference is a direction, not proof of implementation. Never claim production readiness until the wider work is verified.

## Owner follow-up

The next rollout also includes a dedicated Document Studio design pass: inventory actual templates and their data/rendering paths, revise shared document typography, letterheads, tables and page-break rules, verify each template in editor and actual print/PDF output. Brighter purposeful workspace accents must retain contrast, official brand colours and consistent meaning.
