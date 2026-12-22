## What I did

The Contact language switch now carries the same validated campaign UUID and the three bounded acquisition labels that the brief accepts. It works in both languages and the server-rendered picker uses the same explicit allowlist. Existing service/offer prefill remains; unrelated pages, unknown query fields, visitor history and storage do not gain tracking. Search canonical URLs remain unchanged.

## Checks

| Check                     | Command                                                                                                                | Actual result                                                                                                                                                                                                                                                                         |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Real pre-fix reproduction | Isolated Chromium on fictional ready campaign                                                                          | `REPRODUCED: anonymous EN Contact locale picker href=/fr/contact/?service=identity&goal=launch and final path=/fr/contact/?service=identity&goal=launch dropped campaign and UTM, while service/goal remained.`                                                                       |
| Shared sanitizer          | Node assertions for exact normalized UUID/token, invalid/oversized query rejection, unchanged origin/route attribution | `PASS 4 shared sanitizer checks: UUID/token, length/query rejection, unchanged external-origin and known-route attribution`                                                                                                                                                           |
| Scoped client lint/format | `vp check` on SiteLayout.tsx and briefAttribution.ts                                                                   | `pass: Found no warnings or lint errors in 2 files`                                                                                                                                                                                                                                   |
| Diff                      | `git diff --check`                                                                                                     | No output, exit 0                                                                                                                                                                                                                                                                     |
| Exact post-fix browser    | Isolated Chromium and PostgreSQL                                                                                       | `PASS actual anonymous EN↔FR Contact switch retains one validated UUID and three bounded UTM labels; both fictional enquiries attributed to the same campaign in submitted locale. Invalid/unknown values and non-Contact propagation excluded, SEO canonical clean, no page errors.` |
| Raw SSR Contact           | Actual fresh Inertia SSR HTML                                                                                          | `PASS raw SSR Contact picker keeps only bounded acquisition fields and original service, with a clean canonical.`                                                                                                                                                                     |

## Screenshots

No visual redesign. Proof is the actual language link/redirect, clean canonical, and scoped database rows from fictional requests. No lead was submitted during the pre-fix check.

## Self-review against the guide

The existing Contact form and language picker are reused. No additional fields, third-party scripts, cookie changes, dashboard metrics or publishing.

## Data

No migrations or owner/production data changes. All browser fixtures are fictional with array mail transport and an isolated PostgreSQL schema.

## Speed

No new query, dependency or network request. Both the picker and submit path reuse the same small sanitizer.

## Questions and gaps

Referrer origin and source-page rules remain unchanged; the locale picker does not forward visitor history.
