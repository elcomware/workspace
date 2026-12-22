## What I did

Calendars now lets an authorised organisation manager confirm the current accounting year for one legal entity. The manager reviews the exact dates and confirms them explicitly. Known conflicting periods or frozen reviewed-policy dates block confirmation. Existing accounting dates and the company reporting year are not changed.

The shared accounting-year resolver returns explicit saved years, distinguishes future dates projected from a confirmed baseline, and returns no result for dates before the baseline or gaps in known history.

A prospective start-month preview shows the transition year and the following full year. It flags recorded future periods, invoices or frozen Finance/Payroll policy activations. It also shows when both ranges use one existing fiscal reference sequence; no references or counters are modified. This is deliberately a preview, not a change to the entity’s calendar.

## Checks

- Test first: the new endpoints returned 404 before implementation. A separate PostgreSQL regression initially accepted an overlap; the added native range constraint detects it.
- Synthetic PostgreSQL: 19 passed, 240 assertions. Overlap rejected with SQLSTATE `23P01`; the resolver does not fill a known gap. The future-period warning and a preserved fiscal counter were verified against stored records.
- SQLite: 18 passed, 236 assertions, 1 intentional skip for the PostgreSQL range constraint.
- Scoped PHPStan returned 0 errors; Pint, frontend formatting and diff check passed. Exact types/client/SSR build passed.
- Actual Chromium: keyboard-named checkbox and selector, explicit baseline persisted on reload, second entity stayed unconfirmed, January-to-July preview used one FY label, no future write control, and no French-phone page errors or horizontal overflow.

## Screenshots

- `accounting-preview-en-1440.png`: confirmed entity and read-only January-to-July preview.
- `accounting-preview-fr-390.png`: French baseline, month selection and both date ranges.

## Self-review against the guide

Scoped contracts expose only evidence indicators, not records from another module. Existing company reporting, Finance and Payroll consumers still behave as before. No effective calendar change is possible through this slice.

## Data

One additive table, with a tenant-scoped legal entity and actor. Confirmation uses the entity row lock; the PostgreSQL exclusion constraint guards overlapping ranges without an extension. Closed periods, approved-policy snapshots and issued references are untouched.

## Speed

Read-only checks use scoped existence queries and are requested only for the selected entity. The calendar resolver uses the entity and date index. No external calls or new dependency.

## Questions and gaps

Before allowing entity accounting calendar changes, migrate the applicable Finance and Payroll views/calculations and fiscal reference allocation to the shared resolver and verify them together. Do not use projected years as authoritative historical dates.
