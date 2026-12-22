"""Exercise reference allocation against a disposable local PostgreSQL database."""
import concurrent.futures
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys

if len(sys.argv) != 2:
    raise SystemExit("Usage: numbering-concurrency.py PATH_TO_WORKSPACE")
base = Path(__file__).resolve().parent
repo = Path(sys.argv[1]).resolve()
slug = "m1-numbering-" + secrets.token_hex(6)
php = os.environ.get("PHP_BINARY", "php")


def run(mode, *args, org=slug):
    command = [php, str(base / "numbering-concurrency.php"), str(repo), mode, org, *args]
    result = subprocess.run(command, capture_output=True, text=True, timeout=30, check=True)
    return result.stdout.strip().splitlines()


run("create")
with concurrent.futures.ThreadPoolExecutor(max_workers=8) as executor:
    outputs = list(executor.map(lambda _: run("workers", "5", "QA"), range(8)))
numbers = sorted(number for group in outputs for number in group)
assert numbers == [f"QA-{i:02d}" for i in range(1, 41)], numbers
rollback = json.loads(run("rollback")[0])
assert rollback == {"reserved": "QA-41", "next": "QA-41"}, rollback
assert run("workers", "2", "QB") == ["QB-01", "QB-02"]
other = "m1-numbering-" + secrets.token_hex(6)
run("create", org=other)
assert run("workers", "2", "QA", org=other) == ["QA-01", "QA-02"]
yearly = json.loads(run("yearly")[0])
assert yearly == ["PRO-2026-0001", "PRO-2027-0001", "PRO-2026-0002"], yearly
print(json.dumps({
    "workers": 8,
    "transactions": 40,
    "unique": len(set(numbers)),
    "first": numbers[0],
    "last": numbers[-1],
    "rollback": rollback,
    "scope_isolation": True,
    "tenant_isolation": True,
    "yearly": yearly,
}))
