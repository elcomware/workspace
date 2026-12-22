# Google Drive · Copy a published document

## What I did

Added one manual transfer from the existing Google Drive connection card: select one published
Website Media PDF or DOCX (maximum 4 MiB), check the named Google account, and choose **Copy to
My Drive**. It sends the original binary to My Drive root, without Google Docs conversion,
folder selection, permission changes, import or sync. The list shows the latest 50 eligible
documents available to the signed-in integration manager.

The Media module owns the contract for an exact current published version. It requires canonical
Website-library view rights, non-archived publishable space, non-trashed item/folder, exact tenant
and asset relationship, clean scan status, a published original on the canonical key, supported
type, bounded bytes and matching SHA-256. No private object fallback. The destination is pinned to
the connection revision shown in the confirmation; the successful OAuth callback advances that
revision so a form opened during reconnection cannot silently change Google accounts.

## Checks

| Check                               | Result                                                                                   |
| ----------------------------------- | ---------------------------------------------------------------------------------------- |
| SQLite OAuth + copy suite           | 9 passed / 125 assertions                                                                |
| PostgreSQL 17 OAuth + copy suite    | 9 passed / 125 assertions                                                                |
| Scoped PHPStan, Pint, TS formatting | Passed                                                                                   |
| Whole TypeScript and normal build   | Passed; Wayfinder generated with forms                                                   |
| PostgreSQL FK index audit           | The same 2 existing Slack misses both with and without the copy migration; no Drive miss |

Only synthetic credentials, published files and fake Google HTTPS responses were used. Tests
prove that manager-without-Media rights, other tenant, unpublished/withdrawn file, dirty scan,
incorrect physical bytes, changed connection and expired/revoked token do not send document
bytes. The fake provider stores one binary, simulates losing the first response, and rejects
a repeat ID. A wrong checksum does not complete the local receipt; exact metadata does.

## Screenshots

Actual Chromium at 1440 and 390 verified the named destination, exact selected file, disabled
Copy before choosing, one fake upload, verified receipt, and Cancel with no send. No JS error or
page overflow. See `copy-before-selection-en1440.png`, `copy-confirm-en1440.png`,
`copy-saved-en390.png` and `chromium.log`. The French map is separate from the unchanged catalogs;
this browser run was in English. No live Google provider proof.

## Self-review against the guide

Uses existing Panel, Combobox and Button components and no extra workspace navigation. The copy
form starts with no selected file, names the real connected destination, and makes no POST until
the manager clicks the final action. Bounded, fixed Google endpoints ignore account-default
visibility; no permission or arbitrary URL endpoint is called. The OAuth draft may expire;
reconnect explicitly instead of concealing or silently refreshing it. An already-started upload
cannot be recalled after local access changes.

## Data

One tenant/account/version receipt pins the source asset, SHA-256 and Google-generated file ID
before upload. An unknown result keeps that ID. A conflict completes the receipt only after
finding that same Google file with exact untrashed identity, binary MIME, byte count and checksum.
Records contain no file bytes, cached title, secrets or destination email; only the existing
connection owns credentials. The generic audit records success once after exact confirmation.
A withdrawn source blocks retry, but never deletes an already sent Drive file.

## Speed

Selection is bounded and performs no Google HTTP. One explicit copy uses at most the bounded
allocate/upload/conflict-check calls; no queue, scans of Drive, provider retries in the background,
or extra requests after a completed receipt. No database transaction spans provider IO.

## Questions and gaps

Live use requires an approved staging deployment with correct HTTPS callback, Google app
configuration, Drive API enabled and approved consent with `drive.file`; the external Testing
audience can issue refresh tokens that expire after seven days when using this scope. This slice
does not refresh tokens: an expired/revoked current grant requires reconnection. Validate live
Drive roots/metadata with a designated test account and synthetic public document before enabling
production use. No remote permission promises; destination is Google My Drive root under account
policy. No cloud credentials or real files used in verification.

[Google binary upload and reserved IDs](https://developers.google.com/workspace/drive/api/guides/manage-uploads)
· [Drive create parameters](https://developers.google.com/workspace/drive/api/reference/rest/v3/files/create)
· [Google OAuth token lifetime](https://developers.google.com/identity/protocols/oauth2).
