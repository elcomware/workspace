#!/usr/bin/env bash
# Move a client demo to its own address, or move it back. Run in OCI Cloud Shell.
#   client-address.sh polish-abroad|codesria apply    after its Cloudflare record exists
#   client-address.sh polish-abroad|codesria undo
# "apply" first saves a fresh database copy in Cloud Shell. If the new address does not work, it undoes itself.
# Old links keep working: they redirect to the new address. Prints no passwords.
set -uo pipefail
umask 077
key=${KEY:-$HOME/ssh-key-2026-12-10.key}
case "${1:-}" in
  polish-abroad) ip=140.238.103.205 old=140-238-103-205.sslip.io new=polish-abroad.elcomware.com kind=docker folder=/home/ubuntu/polish-abroad/deploy/oci ;;
  codesria) ip=132.145.13.42 old=132-145-13-42.sslip.io new=codesria.elcomware.com kind=nginx folder=/var/www/codesria ;;
  *) echo "Usage: $0 polish-abroad|codesria apply|undo" >&2; exit 2 ;;
esac
site=$1 action=${2:-}
[[ $action =~ ^(apply|undo)$ ]] || { echo "Usage: $0 $site apply|undo" >&2; exit 2; }
stop() { echo; echo "STOPPED: $1"; exit 1; }

# Everything below runs on the server. Each call does one named step.
server() {
  ssh -i "$key" -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=20 -o StrictHostKeyChecking=accept-new "ubuntu@$ip" \
    "sudo -n bash -s -- '$1' '$old' '$new' '$kind' '$folder'" <<'REMOTE'
set -uo pipefail
step=$1 old=$2 new=$3 kind=$4 folder=$5 keep=/root/client-address/$3
fail() { echo "$1" >&2; exit 1; }
if [ $kind = docker ]; then
  cd "$folder" || fail "The site folder was not found."
  compose() { docker compose --progress quiet --env-file .env -f compose.yml "$@"; }
  wp() { compose run --rm --no-deps -T cli wp --path=/var/www/html "$@" </dev/null; }
  dump() { docker exec polishabroad-db-1 sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --quick --triggers --no-tablespaces "$MARIADB_DATABASE"'; }
  both="$new, $old"
  redirect="$old {
	redir https://$new{uri} permanent
}
$new"
  serve() { SITE_HOST=$1 compose up -d --no-deps caddy >/dev/null 2>&1; }
else
  wp() { sudo -u www-data -- wp --path="$folder" "$@" </dev/null; }
  name=$(sed -nE "s/^[[:space:]]*define\( *['\"]DB_NAME['\"] *, *['\"]([A-Za-z0-9_]+)['\"].*/\1/p" "$folder/wp-config.php" | head -n 1)
  dump() { mariadb-dump --single-transaction --quick --triggers --no-tablespaces "$name"; }
  conf() { grep -lE "server_name[^;]*[[:space:]]$1[;[:space:]]" $(readlink -f /etc/nginx/sites-enabled/* /etc/nginx/conf.d/*.conf 2>/dev/null) 2>/dev/null | sort -u; }
fi
places() { dump | grep -oF -- "$1" | wc -l; }
swap() { # from to: understands WordPress's packed values, in every table of the site
  wp search-replace "$1" "$2" --all-tables-with-prefix --precise --skip-plugins --skip-themes --report=0 --quiet || return 1
  wp cache flush --skip-plugins --skip-themes >/dev/null 2>&1; [ "$(places "$1")" = 0 ]
}
case $step in
check)
  [ "$(wp option get home --skip-plugins --skip-themes 2>/dev/null)" = "https://$old" ] || fail "WordPress is not at https://$old now, or its tool did not run."
  [ "$(places "$new")" = 0 ] || fail "The database already mentions $new."
  if [ $kind = nginx ]; then
    [ "$(conf "$old" | wc -l)" = 1 ] || fail "Expected one nginx file for $old."
    certbot plugins 2>/dev/null | grep -q '^\* nginx' || fail "The certificate tool has no nginx support."
  else grep -qx "SITE_HOST=$old" .env || fail "The Docker settings do not hold the expected address."; fi
  [ "$(df -Pk / | awk 'NR==2{print $4}')" -gt 1048576 ] || fail "Less than 1 GB of disk is free." ;;
copy) dump | gzip ;;
certificate) # the site keeps answering at the old address
  mkdir -p "$keep"
  if [ $kind = docker ]; then cp -p .env "$keep/env"; serve "$both"
  else
    file=$(conf "$old"); cp -p "$file" "$keep/nginx"; echo "$file" >"$keep/nginx-file"
    certbot certonly --nginx -n --cert-name "$new" -d "$new" >"$keep/certificate.log" 2>&1 || fail "The certificate for $new was refused. $(grep -m 1 Detail "$keep/certificate.log")"
  fi ;;
switch)
  touch "$keep/database"
  swap "$old" "$new" || fail "The address in the database was not fully changed."
  if [ $kind = docker ]; then sed -i "s/^SITE_HOST=.*/SITE_HOST=$new/" .env; serve "$redirect"
  else
    file=$(cat "$keep/nginx-file")
    { sed "s/${old//./\\.}/$new/g" "$keep/nginx"
      printf '\n# Links already shared with the client keep working.\nserver {\n    listen 80;\n    listen 443 ssl;\n'
      grep -qE 'listen[[:space:]]+\[::\]' "$keep/nginx" && printf '    listen [::]:80;\n    listen [::]:443 ssl;\n'
      printf '    server_name %s;\n    ssl_certificate /etc/letsencrypt/live/%s/fullchain.pem;\n    ssl_certificate_key /etc/letsencrypt/live/%s/privkey.pem;\n    return 301 https://%s$request_uri;\n}\n' "$old" "$old" "$old" "$new"
    } >"$keep/nginx-new"; cat "$keep/nginx-new" >"$file"
    nginx -t >"$keep/nginx.log" 2>&1 || fail "nginx refused the new settings. $(grep -m 1 emerg "$keep/nginx.log")"
    systemctl reload nginx
  fi ;;
files) grep -rlF --include='*.css' --include='*.js' --include='*.json' --include='*.html' -- "$old" "$(if [ $kind = docker ]; then docker volume inspect -f '{{.Mountpoint}}' polishabroad_wp; else echo "$folder"; fi)/wp-content" 2>/dev/null | wc -l ;;
undo)
  [ -d "$keep" ] || fail "There is no earlier change to undo."
  bad=0
  if [ $kind = docker ]; then cat "$keep/env" >.env; serve "$old" || bad=1
  else cat "$keep/nginx" >"$(cat "$keep/nginx-file")"; nginx -t >/dev/null 2>&1 && systemctl reload nginx || bad=1; fi
  if [ -e "$keep/database" ]; then swap "$new" "$old" || bad=1; fi
  [ $bad = 0 ] || fail "Not everything could be put back."
  rm -rf "$keep" ;;
esac
REMOTE
}

opens() { [ "$(curl -s -o /dev/null -m 60 -w '%{http_code}' "$1")" = 200 ]; } # also proves that the certificate is valid
undo() {
  echo "Putting the old address back"
  server undo || stop "please paste this output here before trying anything else."
  opens "https://$old/" && echo "UNDONE: https://$old works as before." || stop "the settings are back, but https://$old did not answer. Paste this output here."
}
if [ "$action" = undo ]; then undo; echo "You can now delete the $site record in Cloudflare."; exit 0; fi

echo "1/6 Checking the record in Cloudflare and the site"
found=$(getent ahostsv4 "$new" | awk '{print $1}' | sort -u | tr '\n' ' ')
[ "$found" = "$ip " ] || stop "$new should point to $ip, set to DNS only. It points to: ${found:-nothing yet}. Nothing was changed."
server check || stop "nothing was changed."
echo "2/6 Saving a fresh database copy"
mkdir -p "$HOME/site-backups"; copy=$HOME/site-backups/address-$site-$(date -u +%Y%m%d-%H%M%S).sql.gz
server copy >"$copy" && zcat "$copy" | tail -n 3 | grep -q 'Dump completed' || { rm -f "$copy"; stop "the database copy failed. Nothing was changed."; }
echo "3/6 Getting the security certificate for $new"
if ! server certificate; then undo; stop "the certificate step failed, so the old address stays."; fi
if [ $kind = docker ]; then
  for _ in $(seq 24); do curl -s -o /dev/null -m 10 "https://$new/" && break; sleep 5; done
  curl -s -o /dev/null -m 10 "https://$new/" || { undo; stop "no certificate for $new after 2 minutes, so the old address stays."; }
fi
echo "4/6 Changing the address inside WordPress (visitors may see an error for a minute)"
server switch || { undo; stop "the old address stays."; }
echo "5/6 Checking the site"
for _ in $(seq 6); do opens "https://$new/" && break; sleep 5; done
bad=
page=$(curl -sL -m 60 "https://$new/")
opens "https://$new/" || bad="the home page does not open"
opens "https://$new/wp-login.php" || bad=${bad:-the sign-in page does not open}
grep -qF "$old" <<<"$page" && bad=${bad:-the home page still uses the old address}
for link in $(grep -oE "https://$new/[^\"' )<>]+\.(jpg|jpeg|png|webp|svg|css|js)" <<<"$page" | sort -u | head -n 12); do opens "$link" || bad=${bad:-a picture or style file does not open}; done
[ "$(curl -s -o /dev/null -m 30 -w '%{redirect_url}' "https://$old/a-page/?x=1")" = "https://$new/a-page/?x=1" ] || bad=${bad:-old links do not redirect}
[ -z "$bad" ] || { echo "Problem: $bad."; undo; stop "the old address stays."; }
echo "6/6 Looking for the old address in saved style files: $(server files) found (these still work through the redirect)"
echo
echo "DONE: https://$new is live. Old links redirect to it."
echo "Database copy: ~/${copy#"$HOME"/}"
echo "To go back: bash $0 $site undo"
