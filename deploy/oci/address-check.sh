#!/usr/bin/env bash
# Read-only: what a demo needs before it moves to its own address. Run in OCI Cloud Shell.
# Changes nothing and prints no passwords or page content.
# Usage: address-check.sh USER@SERVER SSH_KEY NEW_ADDRESS
set -uo pipefail
[ $# = 3 ] && [[ $3 =~ ^[a-z0-9.-]+$ ]] || { echo "Usage: $0 USER@SERVER SSH_KEY NEW_ADDRESS" >&2; exit 2; }
echo "== $3"
ssh -i "$2" -o BatchMode=yes -o ConnectTimeout=15 -o StrictHostKeyChecking=accept-new "$1" "bash -s -- '$3'" <<'REMOTE' || echo "Could not finish the check."
export LC_ALL=C; new=$1
S() { timeout 60 sudo -n "$@" 2>/dev/null; }
box=$(S docker ps --format '{{.Names}}' | grep -m 1 -- '-db-1$')
if [ -n "$box" ]; then
  echo "Runs in: Docker"
  sql() { S docker exec -i "$box" sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec '"$1"' -uroot '"$2"; }
  db=$(S docker exec "$box" sh -c 'printf %s "$MARIADB_DATABASE"')
  env=$(S docker inspect -f '{{index .Config.Labels "com.docker.compose.project.working_dir"}}' "$box")/.env
  echo "Address in the Docker settings: $(S sed -nE 's/^SITE_HOST=//p' "$env")"
else
  echo "Runs in: nginx"
  sql() { S sh -c "exec $1 $2"; }
  f=$(S find /var/www -maxdepth 3 -name wp-config.php | head -n 1)
  db=$(S sed -nE "s/^[[:space:]]*define\( *['\"]DB_NAME['\"] *, *['\"]([^'\"]*)['\"].*/\1/p" "$f")
  echo "Address fixed in wp-config.php: $(S grep -cE "WP_HOME|WP_SITEURL|DOMAIN_CURRENT_SITE" "$f") line(s)"
  echo "nginx names: $(S grep -RhoE '^[[:space:]]*server_name[^;]+' /etc/nginx/sites-enabled /etc/nginx/conf.d | tr -s ' \t\n' ' ')"
  echo "Certificates: $(S ls /etc/letsencrypt/live | grep -v README | tr '\n' ' ')| certbot: $(command -v certbot || echo missing)"
fi
[[ $db =~ ^[A-Za-z0-9_]+$ ]] || { echo "Database not readable."; exit 1; }
t=$(sql mariadb "-N -e \"select table_name from information_schema.tables where table_schema='$db' and table_name like '%options' order by length(table_name) limit 1\"" </dev/null)
home=$(sql mariadb "-N $db -e \"select option_value from $t where option_name='home'\"" </dev/null)
old=${home#*://}; old=${old%%/*}
echo "WordPress address now: $home"
[ -z "$old" ] || echo "Places in the database that hold it: $(sql mariadb-dump "--single-transaction --quick --no-tablespaces $db" </dev/null | grep -oF -- "$old" | wc -l)"
echo "Tools: wp-cli $(command -v wp || echo missing)"
echo "New address points to: $(getent ahostsv4 "$new" | awk 'NR==1{print $1}' | grep . || echo 'nothing yet')"
echo "Web ports in use: $(S ss -tlnH | awk '{n=split($4,a,":"); if (a[n]==80||a[n]==443) print a[n]}' | sort -u | tr '\n' ' ')"
free -m | awk '/^Mem/{print "Memory available: "$7" MB"}'
REMOTE
