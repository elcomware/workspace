#!/usr/bin/env bash
# Read-only inventory of one Linux server. Changes nothing. Prints no passwords, keys, tokens,
# environment values, process arguments or scheduled-job contents.
export LC_ALL=C
S=""; [ "$(id -u)" = 0 ] || { sudo -n true 2>/dev/null && S="sudo -n"; }
t() { timeout 25 "$@" 2>/dev/null; }
h() { printf '\n-- %s --\n' "$1"; }
no_login() { sed -E 's#://[^/@ ]*@#://#g; s#\?[^ ;]*##g'; }

h SYSTEM
( . /etc/os-release && echo "$PRETTY_NAME, $(uname -m), $(nproc) CPU, up $(uptime -p | sed 's/^up //')" )
[ -n "$S" ] || [ "$(id -u)" = 0 ] || echo "No admin rights: some lines below will be missing."
free -m | awk '/^Mem/{print "Memory: "$3" MB used, "$7" MB available of "$2" MB"} /^Swap/{print "Swap: "$3" of "$2" MB used"}'
df -h -x tmpfs -x devtmpfs -x overlay -x squashfs -x efivarfs 2>/dev/null | awk 'NR>1{print "Disk "$6": "$3" used of "$2}'
[ -e /var/run/reboot-required ] && echo "A restart is pending for updates."

h "PORTS (address, program)"
t $S ss -tlnpH | awk '{p="?"; if (match($0,/\(\("[^"]+/)) p=substr($0,RSTART+3,RLENGTH-3); print $4, p}' | sort -u

h "RUNNING SERVICES"
t systemctl list-units --type=service --state=running --no-legend --plain | awk '{print $1}' \
  | grep -Ei 'nginx|apache|httpd|caddy|php|mysql|maria|postgres|redis|valkey|mongo|docker|containerd|node|pm2|supervisor|gunicorn|uvicorn|tomcat|cloudflared|worker|queue|cron|traefik|haproxy' | tr '\n' ' '; echo

if command -v docker >/dev/null; then
  h CONTAINERS
  t $S docker ps -a --format '{{.Names}} | {{.Image}} | {{.Status}} | {{.Ports}}'
  t $S docker compose ls -a | awk 'NR>1{print "compose: "$1, $NF}'
  t $S docker volume ls -q | sed 's/^/volume: /'
fi

h "WEB SITES (names, folders, targets)"
for d in /etc/nginx/sites-enabled /etc/nginx/conf.d /etc/nginx/nginx.conf /etc/apache2/sites-enabled /etc/httpd/conf.d /etc/httpd/conf /etc/caddy; do
  [ -e "$d" ] && t $S grep -RhsE '^[[:space:]]*(server_name|root|proxy_pass|fastcgi_pass|ServerName|ServerAlias|DocumentRoot|ProxyPass|reverse_proxy)[[:space:]]' "$d"
done | sed -E 's/^[[:space:]]+//' | no_login | sort -u | head -40

h CERTIFICATES
for c in $(t $S sh -c 'ls /etc/letsencrypt/live/*/cert.pem'); do
  echo "$(basename "$(dirname "$c")") $(t $S openssl x509 -noout -enddate -in "$c")"
done

h APPLICATIONS
roots=""; for r in /var/www /srv /opt /home /usr/share/nginx; do [ -d $r ] && roots="$roots $r"; done
find_apps() { t $S find $roots -maxdepth 5 \( -name node_modules -o -name vendor -o -name wp-content -o -name .git -o -name .cache \) -prune -o "$@" -print; }
find_apps -type f -name wp-config.php | head -10 | while read -r f; do
  v=$(t $S sed -nE "s/^.wp_version *= *'([^']+)'.*/\1/p" "$(dirname "$f")/wp-includes/version.php")
  n=$(t $S sed -nE "s/^[[:space:]]*define\( *['\"]DB_NAME['\"] *, *['\"]([^'\"]*)['\"].*/\1/p" "$f")
  d=$(t $S sed -nE "s/^[[:space:]]*define\( *['\"]DB_HOST['\"] *, *['\"]([^'\"]*)['\"].*/\1/p" "$f")
  echo "WordPress ${v:-?} in $(dirname "$f") | database $n on $d"
done
find_apps -type f \( -name artisan -o -name package.json -o -name manage.py -o -name docker-compose.yml -o -name compose.yaml -o -name compose.yml \) | head -25
find_apps -type f -name .env | head -10 | while read -r f; do
  echo "settings file $f: $(t $S grep -E '^(APP_URL|DB_CONNECTION|DB_HOST|DB_DATABASE)=' "$f" | no_login | tr '\n' ' ')"
done
echo "Folder sizes:"; t $S du -xsh /var/www/* /srv/* /opt/* /home/* /var/lib/mysql /var/lib/postgresql /var/lib/docker | sort -rh | head -12

h "DATABASES (name, MB)"
if command -v mysql >/dev/null; then
  t $S mysql -N -e "select table_schema, round(sum(data_length+index_length)/1048576,1) from information_schema.tables where table_schema not in ('mysql','sys','information_schema','performance_schema') group by 1" </dev/null || echo "MySQL client present, no local admin sign-in"
fi
if command -v psql >/dev/null; then
  t $S -u postgres psql -Atc "select datname, round(pg_database_size(datname)/1048576.0,1) from pg_database where not datistemplate" </dev/null || echo "PostgreSQL client present, no local admin sign-in"
fi

h "SCHEDULED JOBS AND BACKUPS"
echo "Scheduled job files: $(t $S sh -c 'ls /etc/cron.d /var/spool/cron/crontabs /var/spool/cron' | grep -vE '^$|:$|^crontabs$' | sort -u | tr '\n' ' ')"
echo "Backup-like files, newest first:"
t $S find $roots /root /var/backups -xdev -maxdepth 5 -type f \( -name '*.sql' -o -name '*.sql.gz' -o -name '*backup*.gz' -o -name '*backup*.zip' -o -name '*.dump' \) -printf '%TY-%Tm-%Td %s bytes %p\n' | sort -r | head -8
echo; echo "Server check finished. Nothing was changed."
