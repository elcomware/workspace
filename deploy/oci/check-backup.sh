#!/usr/bin/env bash
# Prove that the newest site backup opens and its database loads. Run in OCI Cloud Shell.
# Uses a throwaway database container here. The live site and the backup are not touched.
# Usage: check-backup.sh SITE_NAME
set -uo pipefail
umask 077
[ $# = 1 ] && [[ $1 =~ ^[a-z0-9_-]+$ ]] || { echo "Usage: $0 SITE_NAME" >&2; exit 2; }
image=mariadb:11.4
tar=$(ls -1 "$HOME/site-backups/$1"-*.tar 2>/dev/null | sort | tail -n 1)
[ -n "$tar" ] || { echo "NOT VERIFIED: no backup of $1 found." >&2; exit 1; }
work=$(mktemp -d); box=restore-test-$$
trap 'docker rm -fv "$box" >/dev/null 2>&1; rm -rf "$work"' EXIT
stop() { echo; echo "BACKUP NOT VERIFIED: $1"; echo "Do not rely on it yet. The live site was not changed."; exit 1; }
# Database messages can quote saved data, so everything inside quotes is hidden.
hide() { sed -E "s/near '.*/near (hidden)/; s/'[^']*'/(hidden)/g; s/\`[^\`]*\`/(hidden)/g" | cut -c1-200; }

name=$(basename "$tar" .tar)
echo "Checking $name"
echo "1/3 Opening the backup"
tar -C "$work" -xf "$tar" || stop "the backup file cannot be opened."
cd "$work/$name" 2>/dev/null || stop "the backup file has an unexpected layout."
sha256sum --quiet -c SHA256SUMS || stop "a file inside has changed since it was made."
want=$(zcat database.sql.gz | grep -c '^CREATE TABLE')
[ "$want" -gt 0 ] && zcat database.sql.gz | tail -n 3 | grep -q 'Dump completed' || stop "the database copy is cut short."

echo "2/3 Starting a throwaway database (up to 5 minutes)"
command -v docker >/dev/null || stop "Docker is missing here, so the database could not be tested."
timeout 240 docker run -d --name "$box" -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=restored "$image" \
  --innodb-use-native-aio=0 --innodb-buffer-pool-size=64M --max-allowed-packet=256M >/dev/null 2>"$work/error" \
  || stop "the test database could not start here. $(tail -n 3 "$work/error" | hide)"
db() { docker exec -i "$box" mariadb -h127.0.0.1 --max-allowed-packet=256M "$@"; }
ready=
for _ in $(seq 100); do
  if db -e 'select 1' restored </dev/null >/dev/null 2>"$work/error"; then ready=1; break; fi
  [ "$(docker inspect -f '{{.State.Running}}' "$box" 2>/dev/null)" = true ] || break
  sleep 3
done
if [ -z "$ready" ]; then
  echo "What the test database reported:"
  { hide <"$work/error"; docker logs "$box" 2>&1 | grep -iE 'error|denied|cannot|abort|space|memory' | tail -n 6 | hide; }
  docker inspect -f 'state={{.State.Status}} exit={{.State.ExitCode}} out-of-memory={{.State.OOMKilled}}' "$box" 2>/dev/null
  stop "the test database did not start here. This says nothing about the backup itself."
fi

echo "3/3 Loading the backup into it"
if ! zcat database.sql.gz | db restored >/dev/null 2>"$work/error"; then
  echo "What the test database reported:"; grep '^ERROR' "$work/error" | tail -n 2 | hide
  stop "the database copy did not load."
fi
list="select table_name from information_schema.tables where table_schema='restored' and table_type='BASE TABLE'"
got=0 rows=0
for t in $(db -N -e "$list" </dev/null); do
  n=$(db -N -e "select count(*) from \`$t\`" restored </dev/null 2>/dev/null) || stop "a restored table cannot be read."
  got=$((got + 1)) rows=$((rows + n))
done
[ "$got" = "$want" ] && [ "$rows" -gt 0 ] || stop "only $got of $want tables came back, with $rows rows."
echo
echo "BACKUP VERIFIED: $name"
echo "All $got tables loaded into a separate database, with $rows rows."
