#!/bin/sh
set -eu
# Called by PostgreSQL only on a NEW, local-review-only volume.
[ "$POSTGRES_DB" = workspace_local_review ] && [ "$POSTGRES_USER" = review_migrator ] || exit 2
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" --set=runtime_password="$REVIEW_DB_PASSWORD" <<'SQL'
CREATE ROLE review_app LOGIN PASSWORD :'runtime_password';
GRANT CONNECT ON DATABASE workspace_local_review TO review_app;
GRANT USAGE ON SCHEMA public TO review_app;
ALTER DEFAULT PRIVILEGES FOR ROLE review_migrator IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO review_app;
ALTER DEFAULT PRIVILEGES FOR ROLE review_migrator IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO review_app;
SQL
