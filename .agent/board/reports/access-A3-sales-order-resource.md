# A3 · Sales orders — independent resource permissions

## Outcome

First non-Access route family converted to explicit canonical resource actions: `sales.orders.view`, `create`, `confirm`, `accept`, `cancel`, `export`. View is independent of every write; resource-local manage covers view/create only; wildcard covers this registered family without crossing resources. Staff navigation and real order actions use resolved current grants, not a broad module-wide grant. The shared request permission snapshot avoids repeating permission queries, and the server projects exact canonical capabilities for the frontend. The role matrix now renders each domain's own actual operation columns rather than an enormous global table of unavailable cells.

All order endpoints (index, bounded creation options, request, confirm, buyer acceptance, cancellation) use the matching permission; durable mutations lock the current view and action witnesses. Fixed-request creation from a lead also retains the existing source permission until the pipeline family is migrated. The source backlink is not returned to an order-only reader. Existing order-specific redacted collection evidence remains independent, and no finance or buyer-delivery authority is expanded. Browser verification caught a DataTable export toggle difference; the final screen uses the actual allowExport prop so unauthorized export is absent, not a different export mode.

## Verification

SQLite whole repository: 1,072 passed, 25,312 assertions, 140 skipped (1,212 total) before the final export presentation fix; final TypeScript, production build/SSR, VP format/lint, Pint, PHPStan zero, 7,538 matching EN/FR translations, module and token checks zero, navigation/resource Node 11. PostgreSQL order and permission suite 20/485 and zero missing foreign-key indexes. Seed and migration mapping tests prove idempotent concrete grants, no wildcard expansion, resource-local aliases, and old broad code alone no longer provides order access.

Actual Chromium: synthetic owner confirms a requested order; independently provisioned French dark mobile order-viewer sees the same confirmed order, cannot create/confirm/accept/cancel/export, and direct creation choices return 403. Final screenshot verifies export absent for reader and present for owner. Grouped matrix real browser EN/FR selected sales.orders.confirm in the Sales group (9 columns including Resource) while Access retains 14. No real payment, mail, private production database, DNS or deployment.

## Next

Remaining Sales directory/pipeline/proposal reads, data exposure and write operations are a separate contiguous migration because the shared Sales dashboard and directory currently combine multiple resources. The owner-approved canonical-only final cleanup criteria are appended to .agent/tasks/access-resource-permissions.md; mapping old test grants is transitional only, and all remaining broad grant rows, runtime checks, seed definitions and old matrix control must ultimately be removed. Do not interpret this slice as full application authorization completion.
