# T11 · Client-space review and T11b language / staff preview

## What I did

Audited the actual project overview, gate review, timeline, files, messages, support and invoice
navigation in a disposable PostgreSQL workspace. T11b localizes built-in English/French labels
without rewriting user-authored content or canonical states. Pending files are “Files to view” for
readers, while approvers keep their existing action labels. Staff preview tabs use the staff
preview endpoint and its selected grant; the body remains inert and marked as such.

## Checks

Baseline production-mode Chromium at English desktop and French dark phone verified client scope,
approval controls without submission, authorized private file download, unpublished and cross-
project denial, scoped conversations, owned support, and revoked access. It reproduced English
body strings for French and staff preview links to the forbidden live client route. T11b source
passed TypeScript, formatting, PHP Pint and whitespace checks. Exact combined build 63069 passed EN desktop approver, all six FR dark phone views at 390 px with no checked English remnants or overflow, mobile Messages navigation, contextual reader action labels, and protected download/cross-project/revoked scoping. Actual staff Files navigation stayed in the selected-grant preview endpoint with inert content; the corresponding live client route remained 403. No JavaScript errors.

## Screenshots

The scoped evidence directory holds overview, shared file, conversation and support captures in
English desktop and French dark phone. The final staff preview capture is a separate read-only view.

## Self-review against the guide

No grant, invite, membership, approval, support or download permission was changed. No client
action was submitted. Existing read-visit bookkeeping runs on actual GETs. No external URLs were
loaded; proof assets were stored on a private ephemeral disk in a disposable environment.

## Data

No migration or seed changes. All browser evidence uses synthetic accounts and content, no real
client records, mail delivery or common test database.

## Speed

No additional application queries in the preview navigation change; UI copy uses the existing
translation catalog. Portal read projection and query budgets were not expanded by this slice.

## Questions and gaps

Per-client cover/logo and branding authoring are separate. The staff Portal index has a pre-existing
least-privilege gap: synthetic ordinary staff without manage or preview authority received
contact/grant emails in the Inertia data despite the management flag being false. The standalone
synthetic proof and remediation recommendation are recorded separately from this slice. Generated
invoice document artwork/content is outside this interface-change scope.
