# L6b2 — Credential verification, replacement and withdrawal

## Delivered

- Immutable credential PDF revisions and append-only replacement/withdrawal events. The previous PDF survives and becomes superseded only when the replacement is ready. Withdrawal requires an authorized, independent manager and an explicit reason.
- Corrected assessment evidence cannot silently rewrite the original completion or certificate; reissue requires fresh qualifying evidence. Private historical copies remain accessible to the owner.
- Anonymous locale-aware certificate verification publishes only issuer, reference, issue date, status and PDF checksum. No learner identity, course, grade or review reason is public. Missing artifacts cannot verify as valid.
- New PDF revisions contain a QR pointing to the configured verification base URL. No external service or live publication was used.

## Verification

- Full local suite: 1,020 passed, 22,792 assertions, 124 skipped; PHPStan zero errors, Pint, TypeScript, formatter/lint, module isolation (0 references), 6,758 EN/FR translation keys.
- PostgreSQL fresh schema: 23 Learning tests, 574 assertions; no missing foreign-key indexes. Existing synthetic schema upgraded with the new migration; media doctor healthy (Learning artifact-specific backup/restore remains L7).
- Real synthetic browser: French certificate valid, assessment correction triggers review, authorized reissue creates a new valid PDF and supersedes the original, explicit withdrawal makes the replacement withdrawn, learner retains both historical downloads.
- Reissue PDF: 660,865 bytes, one landscape A4 page, SHA-256 `6b5b044a3ad482e532bf66460c3b642a9819b34b240c61ca22cacd9c4ef69204`. QR decoded independently from rendered PDF to the exact local French verification page; public checksum matched the downloaded bytes.
- 24 real authenticated record screenshots at 1440, 1180 and 390 widths, EN/FR, light/dark, staff/learner. No horizontal overflow or browser errors; public lifecycle screenshots and PDF retained in private review evidence.

## Remaining

Transcript and learner register, paid training and participant claims, cohort agenda and attendance, media playback and operational retention/backup. Production credential base URL and branding require deployment configuration; no live deployment, real certificates or payment.
