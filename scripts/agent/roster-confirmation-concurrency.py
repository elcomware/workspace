"""Test simultaneous, distinct confirmations of a single prior revision.

Run with python3 -P because the adjacent repository tokenize.py is not the standard library module.
"""
import concurrent.futures
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import time

if len(sys.argv) != 2:
    raise SystemExit("Usage: roster-confirmation-concurrency.py PATH_TO_WORKSPACE")
base = Path(__file__).resolve().parent
repo = Path(sys.argv[1]).resolve()
slug = "p1-roster-qa-" + secrets.token_hex(6)
php = os.environ.get("PHP_BINARY", "php")


def run(mode, *args):
    command = [php, str(base / "roster-confirmation-concurrency.php"), str(repo), mode, slug, *map(str, args)]
    result = subprocess.run(command, capture_output=True, text=True, timeout=45, check=True)
    return json.loads(result.stdout)


initial = run("create")
start = time.time() + 2
with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
    outcomes = list(pool.map(lambda label: run("worker", initial["previous_id"], initial["fingerprint"], label, start), ["A", "B"]))
assert sorted(item["status"] for item in outcomes) == ["created", "stale"], outcomes
winner = next(item for item in outcomes if item["status"] == "created")
retry = run("worker", initial["previous_id"], initial["fingerprint"], winner["worker"], time.time())
assert retry == {"worker": winner["worker"], "id": winner["id"], "status": "repeated"}, retry
checked = run("check")
assert checked == {"proposals": 2, "entries": 2, "audits": 2, "latest": winner["id"]}, checked
print(json.dumps({"outcomes": outcomes, "retry": retry, "checked": checked}))
