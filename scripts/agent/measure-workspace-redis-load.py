"""Concurrent local PHP kernel samples, not network/production latency."""
import concurrent.futures as futures
import json
import math
import os
import subprocess
import sys
import time

REPO = os.getcwd()
PROBE = sys.argv[1]
SMOKE = '--smoke' in sys.argv[2:]
PATHS = [
    '/dashboard',
    '/work/elcomware-studio/finance?section=chart',
    '/work/elcomware-studio/finance?section=reports&view=health',
]


def once(path):
    start = time.perf_counter()
    try:
        process = subprocess.run(
            ['php', PROBE, REPO, path, 'inertia', 'en'],
            capture_output=True, text=True, timeout=30,
        )
        if process.returncode:
            return {'status': 'error', 'returncode': process.returncode}
        result = json.loads(process.stdout.strip().splitlines()[-1])
        if path == '/dashboard':
            expected = result.get('component') == 'dashboard'
        elif path.endswith('section=chart'):
            expected = result.get('component') == 'finance/books' and result.get('resolved_section') == 'chart'
        else:
            expected = result.get('component') == 'finance/reports' and result.get('resolved_section') == 'reports' and result.get('resolved_report_view') == 'health'
        if not expected:
            return {'status': 'error', 'type': 'UnexpectedResolvedRoute'}
        return {
            'status': result['status'], 'queries': result['queries'],
            'kernel_ms': result['kernel_ms'],
            'wall_ms': round((time.perf_counter() - start) * 1000, 2),
            'bytes': result['body_bytes'], 'peak': result['peak_delta_bytes'],
        }
    except (subprocess.TimeoutExpired, ValueError, IndexError, KeyError) as error:
        return {'status': 'error', 'type': type(error).__name__}


def percentile95(values):
    return round(sorted(values)[math.ceil(len(values) * .95) - 1], 2)


def run(path, concurrency, count):
    with futures.ThreadPoolExecutor(max_workers=concurrency) as pool:
        return list(pool.map(once, [path] * count))


failed = 0
for path in PATHS:
    warm = run(path, 1, 2 if SMOKE else 30)
    warm_failures = sum(row['status'] != 200 for row in warm)
    failed += warm_failures
    print(json.dumps({'route': path, 'warmup': len(warm), 'warmup_failures': warm_failures}), flush=True)
    for concurrency in [1] if SMOKE else [1, 5, 20]:
        start = time.perf_counter()
        rows = run(path, concurrency, 2 if SMOKE else 100)
        ok = [row for row in rows if row['status'] == 200]
        failures = len(rows) - len(ok)
        failed += failures
        summary = {
            'route': path, 'concurrency': concurrency, 'samples': len(rows),
            'failures': failures, 'elapsed_s': round(time.perf_counter() - start, 2),
        }
        if ok:
            summary.update(
                kernel_p95_ms=percentile95([r['kernel_ms'] for r in ok]),
                wall_p95_ms=percentile95([r['wall_ms'] for r in ok]),
                query_min=min(r['queries'] for r in ok),
                query_max=max(r['queries'] for r in ok),
                max_payload=max(r['bytes'] for r in ok),
                max_peak_delta=max(r['peak'] for r in ok),
            )
        print(json.dumps(summary), flush=True)
sys.exit(1 if failed else 0)
