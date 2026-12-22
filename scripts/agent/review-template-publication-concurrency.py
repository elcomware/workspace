"""Concurrent template publication; run with python3 -P (local tokenize.py shadows stdlib)."""
import concurrent.futures
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import time

if len(sys.argv) != 2:
    raise SystemExit("Usage: python3 -P review-template-publication-concurrency.py PATH_TO_WORKSPACE")
base = Path(__file__).resolve().parent
repo = Path(sys.argv[1]).resolve()
slug = "p2-template-qa-" + secrets.token_hex(6)
php = os.environ.get("PHP_BINARY", "php")


def run(mode, *args):
    result = subprocess.run([php, str(base / "review-template-publication-concurrency.php"), str(repo), mode, slug, *map(str, args)], check=True, capture_output=True, text=True, timeout=45)
    return json.loads(result.stdout)


initial = run("create")
assert initial["revision"] == 1
start = time.time() + 2
with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
    outcomes = list(pool.map(lambda _: run("worker", start), [1, 2]))
assert sorted(item["status"] for item in outcomes) == ["published", "stale"], outcomes
checked = run("check")
assert checked == {"versions": 1, "audits": 1, "draft_revision": 2, "draft_cleared": True}, checked
print(json.dumps({"outcomes": outcomes, "checked": checked}))
