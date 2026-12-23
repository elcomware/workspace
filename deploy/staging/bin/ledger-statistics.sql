-- PostgreSQL maintenance owner only, after committed logical restore or large
-- ledger import, before enabling the approved target. Never from application boot.
-- Invoke via a verified owner-only libpq service with sslmode=verify-full.
\set ON_ERROR_STOP on
SELECT current_database() = :'expected_db'
    AND current_user = :'expected_owner'
    AND coalesce((SELECT ssl FROM pg_catalog.pg_stat_ssl WHERE pid = pg_backend_pid()), false)
    AND (SELECT count(*) = 2 FROM pg_catalog.pg_tables
         WHERE schemaname = :'app_schema'
           AND tablename IN ('journal_entries', 'journal_lines')
           AND tableowner = current_user) AS target_ok \gset
\if :target_ok
    SET lock_timeout = '5s';
    SET statement_timeout = '60s';
    SELECT clock_timestamp() AS gate_started \gset
    ANALYZE :"app_schema".journal_entries, :"app_schema".journal_lines;
    SELECT pg_stat_clear_snapshot();
    SELECT count(*) = 2
        AND coalesce(bool_and(last_analyze >= :'gate_started'::timestamptz), false) AS stats_ok
    FROM pg_catalog.pg_stat_user_tables
    WHERE schemaname = :'app_schema' AND relname IN ('journal_entries', 'journal_lines') \gset
    \if :stats_ok
        \echo workspace ledger statistics ready
    \else
        \warn workspace ledger statistics gate not confirmed; keep target closed and recheck from a fresh connection using gate timestamp
        \echo gate_started :gate_started
        SELECT CAST('workspace_ledger_statistics_unconfirmed' AS integer);
    \endif
\else
    \warn workspace ledger statistics target, TLS or owner mismatch; no maintenance was run
    SELECT CAST('workspace_ledger_statistics_target_mismatch' AS integer);
\endif
