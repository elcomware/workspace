#!/usr/bin/env bash
# Copy a WordPress site that runs directly on a server. Run in OCI Cloud Shell.
# Reads only: the site keeps running and nothing on the server is changed.
# Files that its private GitHub repository already holds, byte for byte, are listed instead of copied.
# Old site exports made by the All-in-One WP Migration plugin are left out, and listed. They are not deleted.
# Usage: backup-wordpress-server.sh USER@SERVER SSH_KEY SITE_NAME SITE_FOLDER OWNER/PRIVATE_REPO
set -euo pipefail
umask 077
. "$(dirname "${BASH_SOURCE[0]}")/github-access.sh"
[ $# = 5 ] || { echo "Usage: $0 USER@SERVER SSH_KEY SITE_NAME SITE_FOLDER OWNER/PRIVATE_REPO" >&2; exit 2; }
target=$1; key=$2; site=$3; folder=$4; repo=$5
[[ $site =~ ^[a-z0-9_-]+$ && $folder =~ ^/[A-Za-z0-9/_.-]+$ && $repo =~ ^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$ ]] || { echo "Unexpected name." >&2; exit 2; }
base=$HOME/site-backups; name=$site-$(date -u +%Y%m%d-%H%M%S); limit=${LIMIT_MB:-1300}
mkdir -p "$base"; work=$(mktemp -d "$base/.copy-XXXXXX"); out=$work/$name; mkdir "$out"
trap 'rm -rf "$work"' EXIT
stop() { echo "BACKUP NOT COMPLETE: $1" >&2; echo "The site was not changed." >&2; exit 1; }
on() { ssh -i "$key" -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=20 -o StrictHostKeyChecking=accept-new "$target" "$@"; }

echo "1/6 Checking access to GitHub and the server"
github_access
on "sudo -n test -f '$folder/wp-config.php' && command -v python3 mariadb-dump >/dev/null" || stop "could not sign in, or WordPress was not found in $folder."
db=$(on "sudo -n sed -nE \"s/^[[:space:]]*define\\( *['\\\"]DB_NAME['\\\"] *, *['\\\"]([^'\\\"]*)['\\\"].*/\\1/p\" '$folder/wp-config.php'" | head -n 1)
[[ $db =~ ^[A-Za-z0-9_]+$ ]] || stop "could not read the database name."

echo "2/6 Copying the database"
on "sudo -n mariadb-dump --single-transaction --quick --triggers --no-tablespaces $db" | gzip >"$out/database.sql.gz" || stop "database copy failed."
zcat "$out/database.sql.gz" | tail -n 3 | grep -q 'Dump completed' || stop "the database copy is cut short."
# Files the media library names directly. They are never treated as resized copies.
on "t=\$(sudo -n mariadb -N -e \"select table_name from information_schema.tables where table_schema='$db' and table_name like '%postmeta'\") && for x in \$t; do sudo -n mariadb -N -e \"select meta_value from \$x where meta_key='_wp_attached_file'\" $db; done" >"$work/library" || stop "could not read the media library list."

echo "3/6 Listing the website files (this reads every file, so it can take 10 minutes or more)"
on "sudo -n nice -n 19 python3 - '$folder'" >"$work/server.jsonl" <<'PY' || stop "could not read every website file."
import hashlib, json, os, stat, sys, time
root = sys.argv[1]
def failed(error): raise error
for folder, dirs, files in os.walk(root, onerror=failed):
    for name in files + [d for d in dirs if os.path.islink(os.path.join(folder, d))]:
        path = os.path.join(folder, name); info = os.lstat(path)
        item = {"path": os.path.relpath(path, root)}
        if item["path"].startswith("wp-content/ai1wm-backups/") and name.endswith(".wpress"):
            item.update(left_out=True, size=info.st_size, date=time.strftime("%Y-%m-%d", time.gmtime(info.st_mtime)))
        elif stat.S_ISLNK(info.st_mode): item["link"] = os.readlink(path)
        elif stat.S_ISREG(info.st_mode):
            data = hashlib.sha1(b"blob %d\0" % info.st_size); size = 0   # the name Git gives this content
            with open(path, "rb") as f:
                while block := f.read(1 << 20): data.update(block); size += len(block)
            if size != info.st_size: item["moved"] = True   # changed while it was read: copy it
            item.update(size=size, sha=data.hexdigest())
        else: continue
        print(json.dumps(item))
PY

echo "4/6 Comparing with $repo"
git clone -q --depth 1 --filter=blob:none --no-checkout "$url" "$work/tree" || stop "could not read the repository list."
commit=$(git -C "$work/tree" rev-parse HEAD)
git -C "$work/tree" ls-tree -r HEAD | awk '$2=="blob"{print $3}' | sort -u >"$work/known"
rm -rf "$work/tree"
python3 - "$work" "$out" "$limit" "$base" <<'PY' || stop "see the lines above."
import collections, json, os, re, shutil, sys
work, out, limit, base = sys.argv[1:]; limit = int(limit)
known = set(open(f"{work}/known").read().split())
library = {"wp-content/uploads/" + l.rstrip("\n") for l in open(f"{work}/library", encoding="utf-8", errors="surrogateescape")}
files = [json.loads(l) for l in open(f"{work}/server.jsonl")]
left_out = sorted((f for f in files if f.get("left_out")), key=lambda f: f["date"])
files = [f for f in files if not f.get("left_out")]
names = {f["path"] for f in files}
copy, git, resized = [], [], []
for f in files:
    p = f["path"]
    if re.search(r"[\n\t\r]", p): sys.exit("A file name contains a line break or tab.")
    m = re.match(r"(wp-content/uploads/.*)-\d+x\d+(\.(?:jpe?g|png|webp|gif|avif))$", p, re.I)
    if f.get("sha") in known and not f.get("moved"): git.append(f)
    elif m and "sha" in f and p not in library and (m[1] + m[2] in names or f"{m[1]}-scaled{m[2]}" in names): resized.append(f)
    else: copy.append(f)
mb = lambda rows: sum(f.get("size", 0) for f in rows) // 1048576
print(f"    {len(git)} files, {mb(git)} MB: already in GitHub")
print(f"    {len(resized)} files, {mb(resized)} MB: resized pictures WordPress can make again")
print(f"    {len(copy)} files, {mb(copy)} MB: to copy now")
if left_out:
    print(f"    {len(left_out)} old plugin exports, {mb(left_out)} MB: LEFT OUT of this backup, still on the server")
    for f in left_out:
        n = os.path.basename(f["path"])   # a full name could be enough to download the file, so it is shortened here
        print(f"        {f['date']}  {f['size'] // 1048576:>5} MB  {n[:12]}...{n[-10:]}")
free = shutil.disk_usage(base).free // 1048576
if mb(copy) > limit or mb(copy) * 7 // 2 > free:
    size = collections.Counter()
    for f in copy: size["/".join(f["path"].split("/")[:4][:-1]) or "."] += f.get("size", 0)
    print(f"Too large to store this way (limit {limit} MB; {free} MB free in Cloud Shell). Largest folders:")
    for k, v in size.most_common(12): print(f"    {v // 1048576} MB  {k}")
    sys.exit(1)
enc = dict(encoding="utf-8", errors="surrogateescape")
with open(f"{work}/copy.list", "w", **enc) as f: f.write("".join(x["path"] + "\0" for x in copy))
with open(f"{work}/copy.json", "w") as f: json.dump(copy, f)
for name, rows in (("files-in-github.tsv", git), ("resized-pictures.tsv", resized)):
    with open(f"{out}/{name}", "w", **enc) as f: f.write("".join(f"{x['sha']}\t{x['path']}\n" for x in rows))
with open(f"{out}/left-out.tsv", "w", **enc) as f: f.write("".join(f"{x['date']}\t{x['size']}\t{x['path']}\n" for x in left_out))
PY

echo "5/6 Copying the remaining files and the settings"
on "sudo -n nice -n 19 tar -C '$folder' --null --no-recursion --verbatim-files-from -T - -cf - ; [ \$? -le 1 ]" <"$work/copy.list" | gzip -1 >"$out/website.tar.gz" || stop "website copy failed."
on "cd /etc && sudo -n tar --ignore-failed-read -cf - \$(ls -d nginx php/*/fpm mysql/mariadb.conf.d 2>/dev/null)" | gzip >"$out/project.tar.gz" || stop "settings copy failed."
on "nginx -v 2>&1; php -v | head -n 1; mariadb --version; . /etc/os-release; echo \$PRETTY_NAME" >"$out/versions.txt"

echo "6/6 Checking the copy"
gzip -t "$out"/*.gz || stop "a file is damaged."
python3 - "$work/copy.json" "$out/website.tar.gz" <<'PY' || stop "the copied files do not match the server."
import hashlib, json, sys, tarfile
want = {f["path"]: f for f in json.load(open(sys.argv[1]))}; bad = 0
with tarfile.open(sys.argv[2], "r|gz") as tar:
    for m in tar:
        f = want.pop(m.name[2:] if m.name.startswith("./") else m.name, None)
        if f is None: bad += 1; continue
        if m.issym(): bad += m.linkname != f.get("link"); continue
        if m.islnk(): continue
        h = hashlib.sha1(b"blob %d\0" % m.size); r = tar.extractfile(m)
        for b in iter(lambda: r.read(1 << 20), b""): h.update(b)
        if h.hexdigest() != f.get("sha") and not f.get("moved"): bad += 1; print("    changed during the copy:", m.name)
if want: print(f"    {len(want)} files are missing from the copy")
sys.exit(1 if bad or want else 0)
PY
cat >"$out/restore-files.sh" <<'SH'
#!/usr/bin/env bash
# Usage: restore-files.sh EMPTY_TARGET_FOLDER FOLDER_WITH_A_CLONE_OF_THE_REPOSITORY
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd); target=$1; clone=$2
mkdir -p "$target"; [ -z "$(ls -A "$target")" ] || { echo "The target folder is not empty." >&2; exit 1; }
tar -C "$target" -xzf "$here/website.tar.gz"
while IFS=$'\t' read -r sha path; do
  mkdir -p "$target/$(dirname "$path")"; git -C "$clone" cat-file blob "$sha" >"$target/$path"
  [ "$(git hash-object --no-filters "$target/$path")" = "$sha" ] || { echo "Wrong content: $path" >&2; exit 1; }
done <"$here/files-in-github.tsv"
echo "Files restored. Next, on the new site: wp media regenerate --only-missing --yes"
SH
cat >"$out/RESTORE-FILES.md" <<TXT
# Website files of $name

The files are in three groups, so the backup stays small.

1. website.tar.gz: files that exist nowhere else.
2. files-in-github.tsv: files already in https://github.com/$repo at commit $commit. Keep that commit.
3. resized-pictures.tsv: smaller copies of pictures, which WordPress makes again.

left-out.tsv lists old plugin exports that are NOT in this backup. They were left on the server.

Clone the repository, then run: bash restore-files.sh EMPTY_FOLDER CLONE_FOLDER
Load database.sql.gz, then run: wp media regenerate --only-missing --yes
project.tar.gz holds the nginx, PHP and MariaDB settings from /etc.
TXT
(cd "$out" && sha256sum -- * >"$work/sums" && mv "$work/sums" SHA256SUMS)
tar -C "$work" -cf "$work/$name.tar" "$name" && mv "$work/$name.tar" "$base/"

echo
echo "BACKUP COPIED, NOT YET VERIFIED"
echo "Size: $(du -h "$base/$name.tar" | cut -f1) | copy in Cloud Shell: ~/site-backups/$name.tar"
echo "Keep it private: it contains the site's passwords and data."
