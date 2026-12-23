# L09c · Operator first-run and recovery runbook

## Scope

Short production operator checklist for the first verified owner and organisation, approved release preparation, consistent backup and isolated recovery, migration-compatible rollback and reconciliation. Existing commands and deployment guide were cross-checked. Standalone static and application rollback are explicitly distinct.

## Verification

- Reviewed command signatures and actual verified-owner prerequisite. Markdown formatter passed.
- Hosted source CI [51400670506](https://github.com/elcomware/workspace/actions/runs/51400670506) successful at `0df42ac4528cb4ac5e3c8230e6c2b0058ec9c907`.

## Remaining

No real migration, owner account, SMTP, backup, restore or rollback was executed. The actual isolated rehearsal, approved host, ARM candidate and owner cutover decisions remain outstanding.
