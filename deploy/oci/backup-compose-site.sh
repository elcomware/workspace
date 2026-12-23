#!/usr/bin/env bash
# Copy a running WordPress + MariaDB Compose site off its server. Run in OCI Cloud Shell.
# Reads only: the site keeps running and nothing on the server is changed.
# Usage: backup-compose-site.sh USER@SERVER SSH_KEY COMPOSE_PROJECT PROJECT_FOLDER
set -euo pipefail
umask 077
[ $# = 4 ] || { echo "Usage: $0 USER@SERVER SSH_KEY COMPOSE_PROJECT PROJECT_FOLDER" >&2; exit 2; }
target=$1; key=$2; project=$3; folder=$4
[[ $project =~ ^[a-z0-9_-]+$ && $folder =~ ^/[A-Za-z0-9/_.-]+$ ]] || { echo "Unexpected project or folder name." >&2; exit 2; }
db=${project}-db-1; web=${project}-wordpress-1
out=$HOME/site-backups/$project-$(date -u +%Y%m%d-%H%M%S)
stop() { echo "BACKUP NOT COMPLETE: $1" >&2; echo "The site was not changed. Partial files, if any: $out" >&2; exit 1; }
on() { ssh -i "$key" -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=20 -o StrictHostKeyChecking=accept-new "$target" "$@"; }

# Runs inside the database container, so the password never leaves it or reaches a command line.
login='pick() { eval "v=\${$1:-}; f=\${$1_FILE:-}"; [ -n "$v" ] || { [ -n "$f" ] && v=$(cat "$f"); }; printf %s "$v"; }
first() { for n in "$@"; do r=$(pick "$n"); [ -z "$r" ] || { printf %s "$r"; return; }; done; }
name=$(first MARIADB_DATABASE MYSQL_DATABASE); user=root; MYSQL_PWD=$(first MARIADB_ROOT_PASSWORD MYSQL_ROOT_PASSWORD)
[ -n "$MYSQL_PWD" ] || { user=$(first MARIADB_USER MYSQL_USER); MYSQL_PWD=$(first MARIADB_PASSWORD MYSQL_PASSWORD); }
export MYSQL_PWD; [ -n "$name" ] || exit 9; '
in_db() { on "sudo -n docker exec -i $db sh" <<<"$login$1"; }
count_sql='mariadb -N -u"$user" -e "select count(*) from information_schema.tables where table_schema=\"$name\" and table_type=\"BASE TABLE\""'

echo "1/5 Checking the server"
running=$(on "sudo -n docker inspect -f '{{.State.Running}}' $db $web") || stop "could not sign in, or the containers were not found."
[ "$running" = $'true\ntrue' ] || stop "the containers are not both running."
tables=$(in_db "$count_sql") || stop "could not sign in to the database."
[ "${tables:-0}" -gt 0 ] || stop "the database has no tables."
need=$(on "sudo -n docker exec $web du -sk /var/www/html" | cut -f1)
free=$(df -Pk "$HOME" | awk 'NR==2{print $4}')
echo "    $tables database tables, $((need / 1024)) MB of website files, $((free / 1024)) MB free in Cloud Shell"
[ "$need" -lt $((free * 8 / 10)) ] || stop "not enough free space in Cloud Shell."
mkdir -p "$out"

echo "2/5 Copying the database"
in_db 'exec mariadb-dump -u"$user" --single-transaction --quick --triggers --no-tablespaces "$name"' | gzip >"$out/database.sql.gz" || stop "database copy failed."

echo "3/5 Copying the website files"
# tar reports 1 when a file changes while being read; the archive is still complete and is checked below.
on "sudo -n docker exec $web tar -C /var/www/html -cf - . ; [ \$? -le 1 ]" | gzip >"$out/website.tar.gz" || stop "website copy failed."

echo "4/5 Copying the settings and versions"
on "sudo -n tar -C '$folder' --exclude=node_modules --exclude=.git -cf - . ; [ \$? -le 1 ]" | gzip >"$out/project.tar.gz" || stop "settings copy failed."
on "for c in \$(sudo -n docker ps --filter label=com.docker.compose.project=$project --format '{{.Names}}'); do echo \$c \$(sudo -n docker inspect -f '{{.Config.Image}} {{.Image}}' \$c); done" >"$out/versions.txt"

echo "5/5 Checking the copy"
gzip -t "$out"/*.gz || stop "a file is damaged."
zcat "$out/database.sql.gz" | tail -n 3 | grep -q 'Dump completed' || stop "the database copy is cut short."
copied=$(zcat "$out/database.sql.gz" | grep -c '^CREATE TABLE')
[ "$copied" = "$tables" ] || stop "expected $tables tables but copied $copied."
tar -tzf "$out/website.tar.gz" >"$out/website-files.txt" || stop "the website copy cannot be read."
grep -qx './wp-config.php' "$out/website-files.txt" && grep -q '^./wp-content/' "$out/website-files.txt" || stop "WordPress files are missing from the copy."
tar -tzf "$out/project.tar.gz" >/dev/null || stop "the settings copy cannot be read."
(cd "$out" && sha256sum database.sql.gz website.tar.gz project.tar.gz versions.txt >SHA256SUMS)

# Optional proof: load the database into a throwaway container here in Cloud Shell.
restore="not tested here"
if command -v docker >/dev/null && timeout 20 docker info >/dev/null 2>&1; then
  echo "    Trying a test restore of the database (about a minute)"
  box=restore-test-$$
  trap 'docker rm -fv "$box" >/dev/null 2>&1 || true' EXIT
  if timeout 240 docker run -d --name "$box" -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=restored mariadb:11.4 >/dev/null 2>&1; then
    for _ in $(seq 40); do docker exec "$box" mariadb -h127.0.0.1 -e 'select 1' restored >/dev/null 2>&1 && break; sleep 2; done
    if zcat "$out/database.sql.gz" | docker exec -i "$box" mariadb restored 2>/dev/null; then
      got=$(docker exec "$box" mariadb -N -e "select count(*) from information_schema.tables where table_schema='restored' and table_type='BASE TABLE'")
      [ "$got" = "$tables" ] && restore="passed, $got of $tables tables restored" || restore="FAILED, $got of $tables tables restored"
    else restore="FAILED, the copy did not load"; fi
  fi
fi
tar -C "$(dirname "$out")" -cf "$out.tar" "$(basename "$out")"

echo
echo "BACKUP COPIED AND CHECKED"
echo "Tables: $copied of $tables | website files: $(grep -vc '/$' "$out/website-files.txt") | size: $(du -h "$out.tar" | cut -f1)"
echo "Database test restore: $restore"
echo "Copy in Cloud Shell: ~/${out#"$HOME"/}.tar"
echo "Keep it private: it contains the site's passwords and data."
