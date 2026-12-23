"""Read-only follow-up check for OCI Cloud Shell. Creates, changes and deletes nothing in Oracle Cloud.

Part 1 reads the tenancy. Part 2 signs in over SSH with keys already in ~/.ssh, if any work,
and runs server-check.sh on each running server. No passwords, keys, tokens or billing address are printed.
"""
import datetime as dt
import glob
import json
import os
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor

T = os.environ.get("OCI_TENANCY", "")
REGION = os.environ.get("OCI_REGION", "uk-london-1")
HERE = os.path.dirname(os.path.abspath(__file__))
fails = []


def oci(*args):
    try:
        r = subprocess.run(["oci", *args, "--output", "json"], capture_output=True, text=True, timeout=90)
    except subprocess.TimeoutExpired:
        fails.append(" ".join(args[:3]) + ": timed out")
        return None
    if r.returncode:
        code = next((l.strip().strip(",") for l in r.stderr.splitlines() if '"code"' in l), "failed")
        fails.append(" ".join(args[:3]) + ": " + code)
        return None
    data = json.loads(r.stdout).get("data") if r.stdout.strip() else []
    return data.get("items", data) if isinstance(data, dict) else data


def in_root(*args):
    rows = oci(*args, "--compartment-id", T) or []
    return [r for r in rows if r.get("lifecycle-state") not in ("TERMINATED", "TERMINATING", "DELETED")]


def head(title):
    print("\n=== " + title + " ===", flush=True)


def day(value):
    return (value or "?")[:10]


def ports(rule):
    for key in ("tcp-options", "udp-options"):
        span = (rule.get(key) or {}).get("destination-port-range")
        if span:
            return str(span["min"]) if span["min"] == span["max"] else "%s-%s" % (span["min"], span["max"])
    return "all ports"


PROTOCOL = {"6": "TCP", "17": "UDP", "1": "ICMP", "all": "everything"}


def account():
    head("ACCOUNT AND TRIAL")
    for s in oci("osp-gateway", "subscription-service", "subscription", "list",
                 "--osp-home-region", REGION, "--compartment-id", T) or []:
        start = s.get("time-start")
        print("Plan %s | state %s | started %s" % (s.get("plan-type"), s.get("upgrade-state"), day(start)))
        if s.get("upgrade-state") == "PROMO" and start:
            end = dt.date.fromisoformat(day(start)) + dt.timedelta(days=30)
            print("Trial ends about %s if it is the standard 30 days. Confirm in the console banner." % end)
    today = dt.datetime.now(dt.timezone.utc).replace(hour=0, minute=0, second=0, microsecond=0, tzinfo=None)
    rows = oci("usage-api", "usage-summary", "request-summarized-usages", "--tenant-id", T, "--granularity", "DAILY",
               "--query-type", "COST", "--group-by", '["service","skuName"]',
               "--time-usage-started", (today - dt.timedelta(days=60)).isoformat() + "Z",
               "--time-usage-ended", (today + dt.timedelta(days=1)).isoformat() + "Z") or []
    total, first = {}, {}
    for r in rows:
        amount = float(r.get("computed-amount") or 0)
        if amount:
            key = (r.get("service"), r.get("sku-name"), (r.get("currency") or "").strip())
            total[key] = total.get(key, 0) + amount
            first[key] = min(first.get(key, "9999"), day(r.get("time-usage-started")))
    print("Cost, last 60 days:" + ("" if total else " none reported"))
    for key, amount in sorted(total.items(), key=lambda kv: -kv[1]):
        print("- %.2f %s | %s | %s | since %s" % (amount, key[2], key[0], key[1], first[key]))


def databases():
    head("MANAGED DATABASES AND FILE STORAGE")
    found = False
    for d in in_root("mysql", "db-system", "list"):
        found = True
        print("- MySQL %s | %s | %s | %s | created %s" % (d.get("display-name"), d.get("shape-name"),
              d.get("mysql-version"), d.get("lifecycle-state"), day(d.get("time-created"))))
    for d in in_root("db", "autonomous-database", "list"):
        found = True
        print("- Autonomous %s | always free: %s" % (d.get("display-name"), d.get("is-free-tier")))
    for b in oci("os", "bucket", "list", "--compartment-id", T) or []:
        found = True
        print("- bucket " + b["name"])
    if not found:
        print("none found")


def network():
    head("OPEN PORTS")
    rules = []
    for s in in_root("network", "security-list", "list"):
        rules += [(s["display-name"], r) for r in s.get("ingress-security-rules") or []]
    for g in in_root("network", "nsg", "list"):
        rules += [("group " + g["display-name"], r) for r in
                  oci("network", "nsg", "rules", "list", "--nsg-id", g["id"], "--direction", "INGRESS") or []]
    for name, r in rules:
        print("- %s: %s %s from %s" % (name, PROTOCOL.get(r.get("protocol"), r.get("protocol")), ports(r), r.get("source")))


def servers():
    head("SERVERS")
    out = []
    for i in in_root("compute", "instance", "list"):
        ip = next((v["public-ip"] for v in oci("compute", "instance", "list-vnics", "--instance-id", i["id"]) or []
                   if v.get("public-ip")), None)
        image = (i.get("source-details") or {}).get("image-id")
        image = (oci("compute", "image", "get", "--image-id", image) or {}).get("display-name", "?") if image else "?"
        print("- %s | %s | created %s | %s | %s" % (i["display-name"], i["shape"], day(i.get("time-created")), image, ip))
        if ip and i.get("lifecycle-state") == "RUNNING":
            out.append((i["display-name"], ip))
    return out


def sign_in(ip, keys, known_hosts):
    for user in ("ubuntu", "opc"):
        for key in keys:
            base = ["ssh", "-i", key, "-o", "BatchMode=yes", "-o", "IdentitiesOnly=yes", "-o", "ConnectTimeout=8",
                    "-o", "StrictHostKeyChecking=accept-new", "-o", "UserKnownHostsFile=" + known_hosts, user + "@" + ip]
            if subprocess.run(base + ["true"], capture_output=True, stdin=subprocess.DEVNULL, timeout=30).returncode == 0:
                return base
    return None


def check_server(server, keys, known_hosts):
    name, ip = server
    try:
        base = sign_in(ip, keys, known_hosts)
        if not base:
            return name, "Could not sign in with the keys in Cloud Shell."
        with open(os.path.join(HERE, "server-check.sh")) as script:
            r = subprocess.run(base + ["bash -s"], stdin=script, capture_output=True, text=True, timeout=240)
        return name, r.stdout or "The check returned nothing."
    except subprocess.TimeoutExpired:
        return name, "The server took too long to answer."


def main():
    if not T:
        sys.exit("Run this inside OCI Cloud Shell.")
    account()
    databases()
    network()
    found = servers()
    keys = [k[:-4] for k in glob.glob(os.path.expanduser("~/.ssh/*.pub")) if os.path.exists(k[:-4])]
    keys += [k for k in glob.glob(os.path.expanduser("~/.ssh/*.key")) + glob.glob(os.path.expanduser("~/*.key")) if k not in keys]
    head("INSIDE THE SERVERS")
    print("Keys found in Cloud Shell: " + (", ".join(os.path.basename(k) for k in keys) or "none"))
    if keys:
        with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(4) as pool:
            jobs = [pool.submit(check_server, s, keys, os.path.join(tmp, "hosts-%d" % n)) for n, s in enumerate(found)]
            for job in jobs:
                name, text = job.result()
                print("\n##### " + name + "\n" + text.strip(), flush=True)
    if fails:
        print("\nCould not read:")
        for f in sorted(set(fails)):
            print("- " + f)
    print("\nDone. Nothing was created or changed.")


if __name__ == "__main__":
    main()
