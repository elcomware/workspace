#!/usr/bin/env python3
"""Compare tracked migration paths without executing database operations."""
import argparse
import json
import re
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
MIGRATION = re.compile(r'^(?:database|Modules/[^/]+/database)/migrations/[^/]+\.php$')


def git(repo: Path, *args: str) -> str:
    result = subprocess.run(['git', '-C', str(repo), *args], capture_output=True, text=True, check=False)
    if result.returncode != 0:
        raise SystemExit('Unable to read exact Git revision metadata.')
    return result.stdout


def require_commit(repo: Path, sha: str) -> None:
    if not re.fullmatch(r'[0-9a-f]{40}', sha) or git(repo, 'cat-file', '-t', sha).strip() != 'commit':
        raise SystemExit('Expected an existing exact commit SHA.')


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('candidate')
    parser.add_argument('--repository', type=Path, default=ROOT)
    previous = parser.add_mutually_exclusive_group(required=True)
    previous.add_argument('--previous', help='exact previous application release commit')
    previous.add_argument('--first-release', action='store_true', help='no previous application/database release')
    args = parser.parse_args()
    require_commit(args.repository, args.candidate)
    added = []
    changed = []
    if args.first_release:
        candidates = git(args.repository, 'ls-tree', '-r', '--name-only', '-z', args.candidate).split('\0')
        added = [path for path in candidates if MIGRATION.fullmatch(path)]
    else:
        require_commit(args.repository, args.previous)
        fields = git(args.repository, 'diff', '--name-status', '-z', '--no-renames', args.previous, args.candidate).split('\0')
        if fields[-1] != '' or (len(fields) - 1) % 2 != 0:
            raise SystemExit('Unexpected migration comparison result.')
        for status, path in zip(fields[0:-1:2], fields[1:-1:2]):
            if MIGRATION.fullmatch(path):
                if status == 'A':
                    added.append(path)
                else:
                    changed.append({'status': status, 'path': path})
    print(json.dumps({
        'candidate': args.candidate,
        'previous_release': args.previous,
        'first_release': args.first_release,
        'new_migrations': sorted(added),
        'changed_existing_migrations': changed,
        'schema_rollback_compatible': None,
        'requires_operator_review': True,
    }, indent=2))
    if changed:
        raise SystemExit(2)


if __name__ == '__main__':
    main()
