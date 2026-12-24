# T10a · Dates, times and money through one formatter

Lane: `board/lanes/codex/`. Small, mechanical task, the first slice of T10. Do it file by file.

## Why

People choose their language and time zone in their profile, and each organisation has a currency.
The screens below ignore all of that:

- Some use `date()` / `money()` from `resources/js/components/design-system/OperationsKit.tsx`. These always
  write "FCFA" and read a language setting that is never set.
- Others call `toLocaleDateString`, `toLocaleString`, `Intl.NumberFormat` or `Intl.DateTimeFormat`
  themselves, each in its own way.

The rule in `03-design-system.md` is that every date, time, money amount, number and percentage goes
through `useFormat()` from `resources/js/lib/format.ts`.

## The formatter (read `resources/js/lib/format.ts` first)

```tsx
import { useFormat } from '@/lib/format';

const f = useFormat();
f.date('2026-12-21'); // "21 Dec 2026" in English, "21 déc. 2026" in French
f.dateShort(value); // "21 Dec"
f.dateTime(value); // date and time in the person's time zone
f.money(6800000); // organisation currency: "F CFA 6,800,000" / "6 800 000 F CFA"
f.money(1200, 'EUR'); // another currency when the record has its own
f.number(1234.5, 1); // "1,234.5"
f.percent(0.14); // "14%"  (the value is a ratio, not 14)
```

Rules:

1. `useFormat()` is a React hook: call it once at the top of a component, never inside a loop, a
   condition or a plain function.
2. A plain helper function (outside a component) that formats something takes the formatter as a
   parameter: `function rowLabel(row: Row, f: Formatter)`. Import the type: `import type { Formatter }
   from '@/lib/format'`.
3. Code that runs outside React entirely (rare) uses `makeFormatter(locale, timeZone, currency)`.
4. Empty values: the formatter already returns "—". Remove your own empty checks only if they
   print the same thing.
5. If a record has its own currency field (invoice, payment, contract), pass it:
   `f.money(row.amount, row.currency)`.
6. Percentages: check whether the value is a ratio (0.14) or already a percent (14). For a percent,
   use `f.percent(value / 100)`.
7. Do not change what a screen shows apart from the formatting. No layout, wording or behaviour
   changes. Times shown as relative text ("2 hours ago") can stay as they are.
8. Do not edit `OperationsKit.tsx` and do not delete its `date`/`money`. Other code may still use
   them. Only stop importing them in the files below. `sum` and `today` from OperationsKit are fine.
9. Never touch `Modules/Access/`, `Modules/Jurisdictions/` (another builder) or
   `resources/js/pages/site/` (the public website, task T13).

## Files

Work through the list below and tick each one off in your report. Some files in Part B may use
`toLocaleString` for something that is not a date, money or number (for example a sort key).
Leave those and say so.

### Part A: files importing date or money from OperationsKit (14)

- `Modules/Delivery/resources/js/Components/delivery/desk-model.ts`
- `Modules/Delivery/resources/js/Components/gates/Deliverables.tsx`
- `Modules/Delivery/resources/js/Components/gates/GateCard.tsx`
- `Modules/Delivery/resources/js/Components/home/Budget.tsx`
- `Modules/Delivery/resources/js/Components/home/Client.tsx`
- `Modules/Delivery/resources/js/Components/home/Files.tsx`
- `Modules/Delivery/resources/js/Components/home/Milestones.tsx`
- `Modules/Delivery/resources/js/Components/home/Overview.tsx`
- `Modules/Delivery/resources/js/Components/home/PortfolioTimeline.tsx`
- `Modules/Delivery/resources/js/Components/home/Portfolio.tsx`
- `Modules/Delivery/resources/js/Pages/delivery/index.tsx`
- `Modules/Media/resources/js/Components/media/documents.tsx`
- `Modules/Payroll/resources/js/Pages/payroll/index.tsx`
- `Modules/Portal/resources/js/Pages/portal/index.tsx`

### Part B: files formatting dates or money by hand (40)

- `Modules/Communications/resources/js/Pages/communications/index.tsx`
- `Modules/Delivery/resources/js/Components/home/Charter.tsx`
- `Modules/Delivery/resources/js/Components/home/Files.tsx`
- `Modules/Delivery/resources/js/Components/home/model.ts`
- `Modules/Documents/resources/js/Components/document-export.ts`
- `Modules/Documents/resources/js/Pages/documents/index.tsx`
- `Modules/Finance/resources/js/Pages/finance/index.tsx`
- `Modules/Integrations/resources/js/Pages/integrations/index.tsx`
- `Modules/Marketing/resources/js/Pages/marketing/index.tsx`
- `Modules/Media/resources/js/Components/media/documents.tsx`
- `Modules/Media/resources/js/Components/media/types.ts`
- `Modules/Payroll/resources/js/Pages/payroll/index.tsx`
- `Modules/People/resources/js/Components/people/Hiring.tsx`
- `Modules/People/resources/js/Components/people/Onboarding.tsx`
- `Modules/People/resources/js/Components/people/people-model.ts`
- `Modules/People/resources/js/Components/people/TeamDesk.tsx`
- `Modules/Performance/resources/js/Pages/performance/index.tsx`
- `Modules/Portal/resources/js/Components/billingDocument.ts`
- `Modules/Portal/resources/js/Components/ClientShell.tsx`
- `Modules/Portal/resources/js/Pages/portal/home.tsx`
- `Modules/Publishing/resources/js/Components/locales/locale-config.ts`
- `Modules/Publishing/resources/js/Components/locales/locales-screen.tsx`
- `Modules/Reporting/resources/js/Pages/reporting/index.tsx`
- `Modules/Sales/resources/js/Components/proposals.tsx`
- `Modules/Sales/resources/js/Components/sales-model.tsx`
- `Modules/Strategy/resources/js/Components/strategy/InitiativesSection.tsx`
- `Modules/Strategy/resources/js/Components/strategy/model.ts`
- `Modules/Strategy/resources/js/Components/strategy/types.ts`
- `resources/js/components/design-system/charts.tsx`
- `resources/js/components/design-system/cmsModel.ts`
- `resources/js/components/design-system/CMS.tsx`
- `resources/js/components/design-system/RichEditor.tsx`
- `resources/js/pages/dashboard/day-plan.tsx`
- `resources/js/pages/dashboard/my-work.tsx`
- `resources/js/pages/dashboard/notebook.tsx`
- `resources/js/pages/dashboard/role-desk.tsx`
- `resources/js/pages/dashboard/strategy-pulse.tsx`
- `resources/js/pages/dashboard/types.ts`
- `resources/js/pages/settings/appearance.tsx`
- `resources/js/pages/settings/sessions.tsx`

## Tests

- `npx tsc --noEmit` must pass (it catches wrong formatter calls).
- Add one Pest feature test that changes the test user's `locale` to `fr-FR` and checks that one
  Delivery page and the client portal page still render (status 200). The formatting itself runs
  in the browser, so screenshots are the real proof.

## Screenshots

Use `scripts/agent/screenshot.mjs` (see `01-project.md`) into `storage/agent-review/t10a/`.
Take light mode only, at 1440 and 390:

- one Delivery project page, Delivery budget, People, Sales, Finance, Payroll;
- the client portal (`LOGIN=client`).

Then open the 1440 images with your image viewer or Read tool and check that dates and money look
right.

## Checks and report

- Run the checks from `06-checks-and-report.md` on the whole repository: pest, tsc, phpstan, pint,
  `npx vp check` with no file list, xmod, tokenize with no file list, and media:doctor.
- Skip the fresh install and migrate: this task has no migrations. Say that you skipped them.
- Write the report to `.agent/board/lanes/codex/reports/T10a.md`.
- Post message 003 "Ready for review" in `lanes/codex/from-builder.md`.
- Set the lane STATUS to `ready-for-review`.
- Then wait as described in `board/README.md`, checking `lanes/codex/to-builder.md`.

## Done when

- None of the listed files imports `date` or `money` from OperationsKit.
- None of them formats dates or money by hand.
- All checks pass on the whole repository.
- The screenshots show readable dates and amounts.
