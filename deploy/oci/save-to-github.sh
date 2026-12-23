#!/usr/bin/env bash
# Encrypt the newest site backup and store it in a PRIVATE GitHub repository. Run in OCI Cloud Shell.
# The password never appears on screen and is never uploaded. Without it the backup cannot be opened.
# Usage: save-to-github.sh OWNER/PRIVATE_REPO SITE_NAME
set -euo pipefail
umask 077
. "$(dirname "${BASH_SOURCE[0]}")/github-access.sh"
[ $# = 2 ] && [[ $1 =~ ^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$ && $2 =~ ^[a-z0-9_-]+$ ]] || { echo "Usage: $0 OWNER/PRIVATE_REPO SITE_NAME" >&2; exit 2; }
repo=$1; site=$2; base=$HOME/site-backups; secret=$base/BACKUP-PASSWORD.txt
stop() { echo "NOT SAVED TO GITHUB: $1" >&2; exit 1; }
for tool in git gpg ssh-keygen split jq; do command -v $tool >/dev/null || stop "$tool is missing here."; done
mkdir -p "$base"
tar=$(ls -1 "$base/$site"-*.tar 2>/dev/null | sort | tail -n 1)
[ -n "$tar" ] || stop "no backup of $site found. Run the site backup first."
work=$(mktemp -d "$base/.upload-XXXXXX"); trap 'rm -rf "$work"' EXIT

github_access

if [ ! -s "$secret" ]; then openssl rand -base64 30 >"$secret"; fi
name=$(basename "$tar" .tar)
lock() { gpg --batch --quiet --pinentry-mode loopback --passphrase-file "$secret" "$@"; }
if grep -q "refs/heads/backup/$name$" "$work/refs"; then
  echo "$name is already on GitHub, so nothing is sent again."
else
echo "1/3 Encrypting $name"
free=$(($(df -Pk "$base" | awk 'NR==2{print $4}') * 1024)); size=$(stat -c %s "$tar")
[ $((size * 5 / 2)) -lt "$free" ] || stop "Cloud Shell needs $((size * 5 / 2 / 1048576)) MB free and has $((free / 1048576)) MB."
mkdir "$work/repo"; file=$work/$name.tar.gpg
lock --symmetric --cipher-algo AES256 --output "$file" "$tar" || stop "encryption failed."
[ "$(stat -c %s "$file")" -lt 1500000000 ] || stop "this backup is too large for GitHub. It needs object storage."
split -b 90M -d -a 3 "$file" "$work/repo/$name.tar.gpg.part-"; rm "$file"
(cd "$work/repo" && sha256sum ./*.part-* >SHA256SUMS && cat >RESTORE.md <<TXT
# $name

Encrypted backup. You need the backup password, which is not stored here.

1. sha256sum -c SHA256SUMS
2. cat *.part-* > backup.tar.gpg
3. gpg --output backup.tar --decrypt backup.tar.gpg
4. tar -xf backup.tar

Inside: database.sql.gz, website.tar.gz, project.tar.gz (settings) and versions.txt.
If there is a RESTORE-FILES.md inside, follow it for the website files.
TXT
)

echo "2/3 Sending it to GitHub"
cd "$work/repo"
git init -q && git checkout -q -b "backup/$name" && git add . \
  && git -c user.name='Site backups' -c user.email='backups@users.noreply.github.com' -c core.compression=0 commit -q -m "Encrypted backup $name"
git push -q "$url" "HEAD:refs/heads/backup/$name" || stop "GitHub refused the upload. Check that 'Allow write access' is ticked for the key."
fi

echo "3/3 Downloading it again to check it"
cd "$work"; rm -rf repo; git init -q --bare check
git -C check fetch -q --depth 1 "$url" "refs/heads/backup/$name" || stop "could not read the upload back."
parts=$(git -C check ls-tree --name-only FETCH_HEAD | grep '\.part-' | sort)
want=$(sha256sum <"$tar"); got=$(for p in $parts; do git -C check cat-file blob "FETCH_HEAD:$p"; done | lock --decrypt | sha256sum)
[ "$want" = "$got" ] || stop "the uploaded copy does not open correctly."
echo
echo "SAVED TO GITHUB AND CHECKED"
echo "Private copy: https://github.com/$repo/tree/backup/$name"
echo "NOW SAVE THE PASSWORD: run   cat ~/site-backups/BACKUP-PASSWORD.txt   and store it in your password manager."
echo "Do not paste that password into any chat, email or GitHub page."
