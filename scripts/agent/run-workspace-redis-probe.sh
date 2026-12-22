#!/bin/bash
set -eu
umask 077
scripts="$(cd "$(dirname "$0")" && pwd)"
[ "${WORKSPACE_DISPOSABLE_PERF:-}" = 1 ] || { echo 'Explicit disposable performance fixture required.' >&2; exit 2; }
[ "$#" -ge 1 ] && [ "$#" -le 2 ] || { echo 'Usage: run-workspace-redis-probe.sh /tmp/workspace-perf-source-XXXXXX [--smoke]' >&2; exit 2; }
repo="$(realpath "$1")"
case "$repo" in /tmp/workspace-perf-source-*) ;; *) echo 'Dedicated extracted source directory required.' >&2; exit 2;; esac
[ -f "$repo/artisan" ] && [ -f "$repo/vendor/autoload.php" ] && [ -f "$repo/public/build/manifest.json" ] && [ ! -e "$repo/.env" ] && [ ! -e "$repo/bootstrap/cache/config.php" ] || { echo 'Clean source, locked installed dependencies and built assets required.' >&2; exit 2; }
[ "$#" -eq 1 ] || [ "$2" = --smoke ] || exit 2
for command in php initdb pg_ctl psql redis-server redis-cli openssl python3; do command -v "$command" >/dev/null; done
work=$(mktemp -d /tmp/workspace-performance-XXXXXX)
trap 'test -z "${redis_pid:-}" || kill "$redis_pid" 2>/dev/null || true; pg_ctl -D "$work/pg" -m fast stop >/dev/null 2>&1 || true; rm -rf -- "$work"' EXIT
mkdir -p "$work/redis" "$work/storage"/{app/private,app/public,framework/views,framework/sessions,framework/cache/data,logs}
# The cluster is new and private. Trust is used only during local role creation.
share_args=()
if [ -n "${PG_SHARE_DIR:-}" ]; then share_args=(-L "$PG_SHARE_DIR"); fi
initdb -D "$work/pg" "${share_args[@]}" --auth-local=trust --auth-host=scram-sha-256 --no-locale -E UTF8 > "$work/init.log" 2>&1
printf 'host all all 127.0.0.1/32 trust\n' > "$work/pg/pg_hba.conf"
pg_ctl -D "$work/pg" -l "$work/postgres.log" -o "-h 127.0.0.1 -p 55441 -c unix_socket_directories=''" start >/dev/null
export DB_PASSWORD="$(openssl rand -hex 24)"
psql -h 127.0.0.1 -p 55441 -U "$(id -un)" -d postgres -v ON_ERROR_STOP=1 -c "CREATE ROLE perf_probe LOGIN PASSWORD '$DB_PASSWORD'" -c "CREATE DATABASE workspace_performance_probe OWNER perf_probe" >/dev/null
printf 'host workspace_performance_probe perf_probe 127.0.0.1/32 scram-sha-256\n' > "$work/pg/pg_hba.conf"; pg_ctl -D "$work/pg" reload >/dev/null
export REDIS_PASSWORD="$(openssl rand -hex 24)"
printf 'bind 127.0.0.1\nport 56389\nprotected-mode yes\nrequirepass %s\nsave ""\nappendonly no\ndir %s\n' "$REDIS_PASSWORD" "$work/redis" > "$work/redis/redis.conf"
redis-server "$work/redis/redis.conf" > "$work/redis/redis.log" 2>&1 & redis_pid=$!
for i in {1..15}; do
    kill -0 "$redis_pid"
    REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli -h 127.0.0.1 -p 56389 PING 2>/dev/null | grep -q PONG && break
    sleep 1
done
kill -0 "$redis_pid"
REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli -h 127.0.0.1 -p 56389 PING 2>/dev/null | grep -q PONG
export APP_ENV=testing APP_DEBUG=false APP_URL=http://127.0.0.1:18080 APP_KEY="base64:$(openssl rand -base64 32)" DB_CONNECTION=pgsql DB_DATABASE=workspace_performance_probe DB_HOST=127.0.0.1 DB_PORT=55441 DB_USERNAME=perf_probe DB_URL= CACHE_STORE=redis SESSION_DRIVER=file MAIL_MAILER=array QUEUE_CONNECTION=sync LARAVEL_STORAGE_PATH="$work/storage" APP_CONFIG_CACHE="$work/cache-config.php" LOG_CHANNEL=stderr
export WORKSPACE_PROBE_REDIS=1 REDIS_CLIENT=predis REDIS_HOST=127.0.0.1 REDIS_PORT=56389 REDIS_URL= REDIS_CACHE_DB=1 REDIS_CACHE_CONNECTION=cache REDIS_PREFIX="workspace-probe-$(openssl rand -hex 8):" CACHE_PREFIX=workspace-probe-cache:
cd "$repo"
# Use ONLY the brand new local synthetic database. No freshcheck changes or live network.
php artisan migrate --seed --force > "$work/seed.log" 2>&1 || { echo 'Synthetic migration/seed failed.' >&2; exit 3; }
python3 -I "$scripts/measure-workspace-redis-load.py" "$scripts/measure-workspace-redis.php" "${@:2}"
