# L04d · Canonical locale review manifest

## Scope

Align English home review path and target with owner-approved `/en/` canonical; French remains `/fr/`. The deterministic canonical manifest fingerprint becomes `2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c`. Copy, media originals, hashes and review status remain unchanged. Use the new fingerprint only after full owner review; no actual launch intake has occurred.

## Verification

- Inventory generation and read-only comparison passed with the new exact fingerprint.
- Isolated SQLite: 3 tests / 63 assertions, including editorial draft intake, private media intake and release-shaped media fixture without the docs tree.
- Hosted source CI [51400160150](https://github.com/elcomware/workspace/actions/runs/51400160150) successful at `ec7fcee29217e6e50e06654144a58eda80d0bc2b`.

## Remaining

Approve the complete content, prices, claims, contact, privacy and image decisions; verify both dry runs from the exact ARM artifact in isolated staging. No production or public publication approval.
