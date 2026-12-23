#!/usr/bin/env bash
# Read-only: can anyone on the internet download the old site exports of the All-in-One WP Migration plugin?
# Asks the public site for the file details only. Downloads nothing, changes nothing, prints no full file names.
# Usage: exports-check.sh USER@SERVER SSH_KEY SITE_FOLDER PUBLIC_ADDRESS
set -uo pipefail
[ $# = 4 ] && [[ $3 =~ ^/[A-Za-z0-9/_.-]+$ && $4 =~ ^[a-z0-9.-]+$ ]] || { echo "Usage: $0 USER@SERVER SSH_KEY SITE_FOLDER PUBLIC_ADDRESS" >&2; exit 2; }
folder=$3/wp-content/ai1wm-backups; url=https://$4/wp-content/ai1wm-backups/
files=$(ssh -i "$2" -o BatchMode=yes -o ConnectTimeout=15 -o StrictHostKeyChecking=accept-new "$1" \
  "sudo -n find '$folder' -maxdepth 1 -type f -name '*.wpress' -printf '%s\t%f\n'") || { echo "EXPORT CHECK NOT FINISHED: could not read the folder."; exit 1; }
[ -n "$files" ] || { echo "EXPORT CHECK: there are no old exports."; exit 0; }
open=0 closed=0 unclear=0
while IFS=$'\t' read -r size name; do
  answer=$(curl -sS -I -m 20 "$url$(jq -rn --arg n "$name" '$n|@uri')" 2>/dev/null | tr -d '\r')
  code=$(awk 'NR==1{print $2}' <<<"$answer"); length=$(awk 'tolower($1)=="content-length:"{print $2}' <<<"$answer")
  if [ "$code" = 200 ] && [ "$length" = "$size" ]; then open=$((open + 1))
  elif [[ $code =~ ^(401|403|404|410)$ ]]; then closed=$((closed + 1)); else unclear=$((unclear + 1)); fi
done <<<"$files"
list=$(curl -s -m 20 "$url" | grep -ci 'index of\|\.wpress')
echo "EXPORT CHECK: $open downloadable by anyone who knows the name, $closed blocked, $unclear unclear."
[ "$list" = 0 ] && echo "The folder does not show its file names to visitors." || echo "WARNING: the folder shows its file names to visitors."
