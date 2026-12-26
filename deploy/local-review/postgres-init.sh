#!/bin/sh
set -eu
# Initialize or reconcile only the dedicated local-review database; never rotate credentials.
[ "$POSTGRES_DB" = workspace_local_review ] && [ "$POSTGRES_USER" = review_migrator ] || exit 2
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" --set=runtime_password="$REVIEW_DB_PASSWORD" <<'SQL'
SELECT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'review_app') AS role_exists \gset
\if :role_exists
\else
CREATE ROLE review_app LOGIN PASSWORD :'runtime_password';
\endif
GRANT CONNECT ON DATABASE workspace_local_review TO review_app;
GRANT USAGE ON SCHEMA public TO review_app;
ALTER DEFAULT PRIVILEGES FOR ROLE review_migrator IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO review_app;
ALTER DEFAULT PRIVILEGES FOR ROLE review_migrator IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO review_app;
SQL
