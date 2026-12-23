# Shared by the backup scripts: private access from Cloud Shell to one GitHub repository.
# Sets url and GIT_SSH_COMMAND, or explains the one step that is missing and exits 3.
# Needs: repo=OWNER/NAME, work=an empty private folder, stop=a function that ends the script.
github_access() {
  local seen own old key
  # A private repository looks missing to a visitor who is not signed in.
  seen=$(curl -s -o /dev/null -w '%{http_code}' "https://api.github.com/repos/$repo")
  [ "$seen" != 200 ] || stop "$repo is public. Make it private first."
  [ "$seen" = 404 ] || stop "could not confirm that $repo is private (GitHub answered $seen). Try again later."
  mkdir -p "$HOME/.ssh"
  # GitHub accepts a key for one repository only, so each repository gets its own.
  own=$HOME/.ssh/github-backup-${repo//\//-} old=$HOME/.ssh/github-backup-key
  curl -fsS https://api.github.com/meta | jq -r '.ssh_keys[] | "[ssh.github.com]:443 " + .' >"$work/hosts"
  url=ssh://git@ssh.github.com:443/$repo.git
  for key in "$own" "$old"; do
    [ -f "$key" ] || continue
    export GIT_SSH_COMMAND="ssh -i '$key' -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 -o ServerAliveInterval=20 -o StrictHostKeyChecking=yes -o UserKnownHostsFile='$work/hosts'"
    git ls-remote "$url" >"$work/refs" 2>"$work/error" && return
    grep -qiE 'permission denied|not found|access rights' "$work/error" || stop "could not reach GitHub. Try again later."
  done
  # Cloud Shell runs in FIPS mode, which refuses ed25519 keys.
  [ -f "$own" ] || ssh-keygen -q -t ecdsa -b 256 -N '' -C 'site backups from Oracle Cloud Shell' -f "$own" || stop "could not make the upload key."
  echo
  echo "ONE STEP LEFT: allow this Cloud Shell to write to the private repository."
  echo "1. Open https://github.com/$repo/settings/keys/new"
  echo "2. Title: Oracle backups. Tick 'Allow write access'. Paste this line as the key:"
  echo; cat "$own.pub"; echo
  echo "3. Click 'Add key', then run the same command again."
  echo "If that page does not open, check that $repo exists and that you are signed in."
  exit 3
}
