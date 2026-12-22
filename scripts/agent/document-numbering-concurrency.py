"""Actual document creation under simultaneous local PostgreSQL requests."""
import concurrent.futures
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys

if len(sys.argv) != 2:
    raise SystemExit("Usage: document-numbering-concurrency.py PATH_TO_WORKSPACE")
base = Path(__file__).resolve().parent
repo = Path(sys.argv[1]).resolve()
slug = "m1-doc-qa-" + secrets.token_hex(6)
php = os.environ.get("PHP_BINARY", "php")


def run(mode, *args, org=slug):
    command = [php, str(base / "document-numbering-concurrency.php"), str(repo), mode, org, *args]
    result = subprocess.run(command, capture_output=True, text=True, timeout=45, check=True)
    return result.stdout.strip().splitlines()


run("create")
with concurrent.futures.ThreadPoolExecutor(max_workers=8) as executor:
    outputs = list(executor.map(lambda _: run("workers", "5"), range(8)))
numbers = sorted(number for group in outputs for number in group)
prefix = numbers[0].rsplit("-", 1)[0]
assert numbers == [f"{prefix}-{i:04d}" for i in range(1, 41)], numbers
rollback = json.loads(run("rollback")[0])
assert rollback == {"reserved": f"{prefix}-0041", "next": f"{prefix}-0041"}, rollback
assert json.loads(run("check")[0]) == {"documents": 41, "versions": 41}
other = "m1-doc-qa-" + secrets.token_hex(6)
run("create", org=other)
assert run("workers", "2", org=other) == [f"{prefix}-0001", f"{prefix}-0002"]
print(json.dumps({"workers": 8, "transactions": 40, "unique": len(set(numbers)), "first": numbers[0], "last": numbers[-1], "rollback": rollback, "documents": 41, "versions": 41, "tenant_isolation": True}))
