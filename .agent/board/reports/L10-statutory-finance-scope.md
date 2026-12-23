# L10 · Clear incomplete statutory capability limits

## Scope

UI-only, concise bilingual notices on report navigation (VAT returns and official filings unavailable) and managerial payroll register, existing voucher detail and draft estimate desk (statutory payroll unavailable). Existing help tips give the boundary without heavy text. Existing employee views, permissions, calculations, posting controls, tax/rate settings and records are unchanged. No statutory or legal completion claim.

## Verification

- Translation regression red before new catalog entries, then 1 test / 18 assertions green. Production SSR asset build and TypeScript check passed.
- Actual isolated PostgreSQL and Chromium: 36/36 Finance reports, managerial payroll register and settled estimate desk checks; 12/12 existing voucher detail checks. Both EN/FR, light/dark and 1440/1180/390 widths. Eight ordinary localized scope tooltip checks; notice bounds and no document horizontal overflow, no page errors. Four contact sheets, 48 actual screenshots, inspected by the author. The initial estimate capture loaded before asynchronous settings arrived; the final run explicitly waited for the real populated scope. No financial writes or external provider calls.
- Existing estimate native selectors and broader pre-existing layout details remain separate work; no change to these controls.
- Hosted source CI [51399655604](https://github.com/elcomware/workspace/actions/runs/51399655604) successful at `45df2a52056781fd0ce7efe370202d9c75eb7840`.

## Remaining

Formal statutory payroll, VAT returns and official filing functionality remain explicitly incomplete; rates and policies must be configured by the authorised company/accounting team. This scope notice is not a compliance certification or hosting approval.
