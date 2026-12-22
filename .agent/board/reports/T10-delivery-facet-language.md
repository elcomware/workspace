# T10 · French Delivery facet labels without changing stored values

Shared DataTable now has an opt-in facet display-label mapper. Search can match the display text or canonical value, while checked keys, server query filters, status/priority edits and exports retain canonical values. Existing tables without the opt-in behave as before. Delivery Work uses it for status and priority, including Review displayed as In review/En revue.

Actual isolated PostgreSQL/Chromium French verification opened Statut, searched En revue, selected the displayed French option and confirmed the raw Review value in the URL server table filters. Scoped format/lint/token and whole TypeScript passed. The existing register/mobile column and edit behavior remain unchanged. No actual task edited, no schema/permissions/dependencies changed.
