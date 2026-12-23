#!/usr/bin/env bash
# Encrypt the newest site backup and store it in a PRIVATE GitHub repository. Run in OCI Cloud Shell.
# The password never appears on screen and is never uploaded. Without it the backup cannot be opened.
# Usage: save-to-github.sh OWNER/PRIVATE_REPO SITE_NAME
set -euo pipefail
umask 077
[ $# = 2 ] && [[ $1 =~ ^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$ && $2 =~ ^[a-z0-9_-]+$ ]] || { echo "Usage: $0 OWNER/PRIVATE_REPO SITE_NAME" >&2; exit 2; }
repo=$1; site=$2; base=$HOME/site-backups; key=$HOME/.ssh/github-backup-key; secret=$base/BACKUP-PASSWORD.txt
stop() { echo "NOT SAVED TO GITHUB: $1" >&2; exit 1; }
for tool in git gpg ssh-keygen split jq; do command -v $tool >/dev/null || stop "$tool is missing here."; done
mkdir -p "$base" "$HOME/.ssh"
tar=$(ls -1 "$base/$site"-*.tar 2>/dev/null | sort | tail -n 1)
[ -n "$tar" ] || stop "no backup of $site found. Run the site backup first."
work=$(mktemp -d "$base/.upload-XXXXXX"); trap 'rm -rf "$work"' EXIT

# A private repository looks missing to a visitor who is not signed in.
seen=$(curl -s -o /dev/null -w '%{http_code}' "https://api.github.com/repos/$repo")
[ "$seen" != 200 ] || stop "$repo is public. Make it private first."
[ "$seen" = 404 ] || stop "could not confirm that $repo is private (GitHub answered $seen). Try again later."

# Cloud Shell runs in FIPS mode, which refuses ed25519 keys.
[ -f "$key" ] || ssh-keygen -q -t ecdsa -b 256 -N '' -C 'site backups from Oracle Cloud Shell' -f "$key" || stop "could not make the upload key."
curl -fsS https://api.github.com/meta | jq -r '.ssh_keys[] | "[ssh.github.com]:443 " + .' >"$work/hosts"
export GIT_SSH_COMMAND="ssh -i '$key' -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 -o StrictHostKeyChecking=yes -o UserKnownHostsFile='$work/hosts'"
url=ssh://git@ssh.github.com:443/$repo.git
if ! git ls-remote "$url" >"$work/refs" 2>"$work/error"; then
  grep -qiE 'permission denied|not found|access rights' "$work/error" || stop "could not reach GitHub. Try again later."
  echo
  echo "ONE STEP LEFT: allow this Cloud Shell to write to the private repository."
  echo "1. Open https://github.com/$repo/settings/keys/new"
  echo "2. Title: Oracle backups. Tick 'Allow write access'. Paste this line as the key:"
  echo; cat "$key.pub"; echo
  echo "3. Click 'Add key', then run the same command again."
  echo "If that page does not open, check that $repo exists and that you are signed in."
  exit 3
fi

if [ ! -s "$secret" ]; then openssl rand -base64 30 >"$secret"; fi
name=$(basename "$tar" .tar)
lock() { gpg --batch --quiet --pinentry-mode loopback --passphrase-file "$secret" "$@"; }
if grep -q "refs/heads/backup/$name$" "$work/refs"; then
  echo "$name is already on GitHub, so nothing is sent again."
else
echo "1/3 Encrypting $name"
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
TXT
)

echo "2/3 Sending it to GitHub"
cd "$work/repo"
git init -q && git checkout -q -b "backup/$name" && git add . \
  && git -c user.name='Site backups' -c user.email='backups@users.noreply.github.com' commit -q -m "Encrypted backup $name"
git push -q "$url" "HEAD:refs/heads/backup/$name" || stop "GitHub refused the upload. Check that 'Allow write access' is ticked for the key."
fi

echo "3/3 Downloading it again to check it"
cd "$work"; git clone -q --depth 1 --branch "backup/$name" "$url" check || stop "could not read the upload back."
(cd check && sha256sum --quiet -c SHA256SUMS) || stop "the uploaded copy is damaged."
want=$(sha256sum <"$tar"); got=$(cat check/*.part-* | lock --decrypt | sha256sum)
[ "$want" = "$got" ] || stop "the uploaded copy does not open correctly."
echo
echo "SAVED TO GITHUB AND CHECKED"
echo "Private copy: https://github.com/$repo/tree/backup/$name"
echo "NOW SAVE THE PASSWORD: run   cat ~/site-backups/BACKUP-PASSWORD.txt   and store it in your password manager."
echo "Do not paste that password into any chat, email or GitHub page."
