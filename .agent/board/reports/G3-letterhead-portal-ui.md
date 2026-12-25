# G3 · Buyer letterhead

## Delivered

The existing generation register now recognizes only the reviewed email-signature v1 and A4 letterhead v1 capabilities. It displays the corresponding validated form, retains the single reservation and after-commit generation dispatch, and uses fixed capability-specific attachment names. The A4 output is HTML with browser print guidance, not an uploaded logo or server-generated PDF. Unrecognized capabilities remain unavailable.

## Verification

- PostgreSQL 17: 19 tests, 795 assertions including actual provider-observation-to-Finance-posting, full settlement, grants and delivery; transport is synthetic, not live.
- SQLite: 16 tests, 554 assertions.
- On integration parent ad6d7918: production frontend build, whole npm check (1390 formatted and 567 linted files), EN/FR canonical catalogues (6354 keys), and actual local browser workflows.
- Actual two synthetic Finance-settled buyers, EN desktop and FR dark mobile, entered the letterhead, reserved once, processed the database queue, refreshed status and downloaded verified letterhead.html. The attachment had the expected A4 style and escaped fields; no inline script, foreign-grant access, shell duplication, horizontal overflow, or browser exceptions. No external payment or real customer records were used.

## Limits

Operational generation/dispatch remains default-off and subject to verified buyer, exact reviewed capability, current settlement, grant window and restrictions. No new capability formats, arbitrary HTML, upload, live payment, deployment or schema change. Hosted CI must pass on the final integration candidate.
