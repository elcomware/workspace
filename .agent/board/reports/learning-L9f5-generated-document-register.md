# L9f5 — Retained generated documents

## Scope

Show the buyer's retained completed generated-document records alongside other client documents. Do not claim access to a pending, absent, purged or expired output. The final download remains the existing independently reauthorized CSRF-protected POST attachment.

## Implementation

- Scan bounded, tenant-and-buyer scoped completed output metadata by actual creation date and grant ID. Batch reuse the existing immutable grant/order/consent projection, including current verified identity epoch. Match literal search against accepted titles/reference; retain the scan frontier when candidate proof or search excludes a row.
- Never select encrypted output bytes in the list. The chosen row provides the existing check-and-download action only when result access is configured. The actual endpoint still independently resolves current authorization, holds, reviewed capability, expiry and integrity. Never render private generated HTML inline in the browser.
- Reuse the grant directory's exact matching rather than maintain a second verifier.

## Verification

Red HTTP filter 422 before implementation. SQLite generation tests 4/179, including reserved versus completed, expiry, verification epoch, another buyer, disabled/enabled download action and rejection after an actual hold. Integrated PostgreSQL automatic buyer acceptance (software file, signature and letterhead): 3/451 assertions, including generated records and exact attachment through the existing endpoint. Full fresh PostgreSQL 62/3,414 before six additional integration assertions, zero missing foreign-key indexes. Full SQLite 1,029 passed, 23,684 assertions, 138 skipped. PHPStan zero errors, Vite+, TypeScript, SSR and module isolation passed.

Actual synthetic browser showed the one retained generated record, one client shell and the true check-and-download control. The separate browser process intentionally lacked the fixture-only reviewed renderer configuration; current authority denied the download. The exact real download with reviewed synthetic configuration passed the integrated HTTP tests, including byte digest. A further scratch configuration-cache attempt was blocked by freshcheck's isolation guard and abandoned. No runtime configuration or production settings changed. The full browser download and phone proof remain unverified; no claim to the contrary. Private screenshots are not committed.

## Remaining

Full integrated raster acceptance and real provider/renderer onboarding are separate. No live payment, document renderer approval or deployment is enabled.
