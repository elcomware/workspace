# Elcomware | first release and recovery runbook

**Operator checklist, not deployment approval.** Do not execute on the real host until Frankline approves staging, the hosting owner confirms separate targets, the ten launch gates have evidence, and the public switch is approved. The current one-page site remains the public fallback.

## 1. First run and first owner

1. Record the exact green Git commit, passing CI, reviewed ARM64 runtime and edge digests, release checksum, migrations and compatibility with the prior release. Verify private ingress, HTTPS, SSR, application preflight, profile guards, PostgreSQL 18 and verified TLS, Redis TLS, separate runtime and migration roles, independent storage, protected secrets and SMTP. Use a fresh dedicated target; no development or demonstration seeders.
2. Verify database and role identity independently before applying only the reviewed versioned migrations with the migration role. The normal runtime never receives its password. Confirm application and queue health; no public traffic yet.
3. Use the existing `workspace:provision-identity` operator command for the explicitly authorised owner, with its production confirmation option. It creates an unverified identity without granting access or sending mail. The owner completes the normal password recovery and email verification using the approved SMTP service. No shared default passwords, manual email-verification database edits, or real credentials in logs.
4. Once the owner is verified, use `workspace:bootstrap-organization` for the approved Elcomware organisation and currency, with production confirmation. Recheck actual role and member access. Preview `workspace:prepare-public-site <editor-membership-id>`; after explicit setup approval, repeat with `--apply-setup --confirm`. It prepares the empty primary website, EN/FR locales and regular media libraries without importing content, prints the website ID, and refuses partial or incompatible setup rather than overwriting it. Do not provision demo members or financial history. Use only the reviewed content draft/media import after the exact current manifest hash is approved; read-only preview first. Publish only owner-approved exact revisions and rights-cleared assets.

## 2. Release

- Run the same verified immutable ARM artifact in isolated staging. Confirm public English/French paths and metadata, ordinary enquiry/careers workflows, client sign-in, staff authentication and authorization, data separation, workers and backups. No real mail or integration calls in testing.
- Record backup and previous release identity, migration set, tested compatibility, expected downtime and recovery owner. Stop if the actual target or proposed migration differs.
- With explicit owner cutover approval, activate only the approved release through the existing host process. Verify canonical HTTPS, login, client portal, public pages, media and ordinary task flows. Keep the prior one-page/Astro release available. Keep the English apex compatibility response until the separate browser-cache and rollback review allows changing it.
- Watch the privacy-aware operations log and `workspace:failed-jobs-count`. Alert on unhealthy processes, failed job count, missing log signal, database and Redis health, memory pressure and request latency. Never automatically replay external sends.

## 3. Back up and restore

Keep a consistent PostgreSQL restore point and the corresponding private and public media originals, with a date, previous exact release identifier and checksum. Preserve the original application encryption key in a separate protected secret store. Secure and restrict access to backup artifacts; never place backups or credentials in GitHub. Agree recovery point/time targets with the owner and measure them, not just estimate.

Rehearse restoration to a new isolated target with mail, integrations and worker delivery disabled; check identity, schema/migration history, tenant authorization, one private and one public media original by expected hash, and a finance report/export using synthetic or separately approved data. Record elapsed recovery and any reconciliation required. A production restore is a separate authorised incident response, never a test.

### Optional commerce process

Do not activate commerce or start its dedicated database worker during an ordinary release. Review [Commerce readiness](COMMERCE-READINESS.md) separately for the named opt-in worker, one scheduler, operational health, sandbox and actual activation gates. No external replay or provider setting changes are part of this runbook.

## 4. Return to the previous release

If application health fails, pause new writes and external job delivery, identify the previous immutable release and check the migration compatibility matrix. If the previous code is compatible with the persisted state, restore that release through the approved host procedure without rolling back data. If not compatible, stop and use the reviewed forward-fix or recovery procedure; do not assume reverting application files reverts database changes. Reconcile writes and pending external actions after the chosen restore point. No blind queue replay. For a public-site-only rollback the prior approved static release remains available, distinct from application and database recovery.

Record exact observed result, time, release/backup identifiers and who approved the decision. Refer to `DEPLOYMENT.md` and the isolated staging checklist for detailed checks. Actual ARM artifact, live hosting, staging/restore rehearsal and owner approval remain outstanding.
