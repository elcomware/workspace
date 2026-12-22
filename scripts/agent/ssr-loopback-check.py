"""Check the built SSR server in an isolated Linux test environment."""
import pathlib
import subprocess
import time
import urllib.request

PORT = 13714
PORT_HEX = f"{PORT:04X}"


def listeners():
    addresses = []
    for file in ("/proc/net/tcp", "/proc/net/tcp6"):
        for line in pathlib.Path(file).read_text().splitlines()[1:]:
            parts = line.split()
            if parts[1].endswith(":" + PORT_HEX) and parts[3] == "0A":
                addresses.append(parts[1])
    return addresses


if listeners():
    raise SystemExit("Refuse to start: SSR port already has a listener.")
process = subprocess.Popen(
    ["node", "bootstrap/ssr/app.js"],
    stdout=subprocess.DEVNULL,
    stderr=subprocess.DEVNULL,
)
try:
    for _ in range(20):
        if process.poll() is not None:
            raise SystemExit("SSR process exited unexpectedly.")
        if listeners():
            break
        time.sleep(0.25)
    expected = ["0100007F:" + PORT_HEX]
    actual = listeners()
    if actual != expected:
        raise SystemExit(f"Expected loopback only, observed: {actual}")
    with urllib.request.urlopen("http://127.0.0.1:13714/health", timeout=5) as response:
        if response.status != 200:
            raise SystemExit("Loopback health failed.")
    print("SSR loopback-only listener and health passed.")
finally:
    process.terminate()
    try:
        process.wait(timeout=5)
    except subprocess.TimeoutExpired:
        process.kill()
        process.wait()
