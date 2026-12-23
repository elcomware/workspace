#!/usr/bin/env python3
"""Read-only release inventory check; not an image, host or deployment attestation."""
import argparse
import hashlib
import json
import re
import subprocess
import tarfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
MANIFEST = 'deploy/production/content-review/manifest.json'
REFERENCE = 'deploy/production/content-review/release-assets/'
SOURCES = {
    'service-concept-identity': 'deploy/coming-soon/art/identity.webp',
    'service-concept-digital': 'deploy/coming-soon/art/digital.webp',
    'service-concept-spaces': 'deploy/coming-soon/art/spaces.webp',
    'social-card-en': 'deploy/coming-soon/art/share-en.jpg',
    'social-card-fr': 'deploy/coming-soon/art/share-fr.jpg',
    'brand-logo': 'docs/prototype-v11/prototype/public/brand/elcomware-dark.svg',
    'favicon': 'docs/prototype-v11/prototype/public/brand/favicon.svg',
    'hero-poster': 'docs/prototype-v11/prototype/public/images/elcomware-film.webp',
}


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def packaged(source: str) -> str:
    return REFERENCE + Path(source).name if source.startswith('docs/') else source


def verify_review(archive_path: Path, expected_fingerprint: str) -> int:
    wanted = {MANIFEST, *(packaged(source) for source in SOURCES.values())}
    seen = {}
    with tarfile.open(archive_path, mode='r|gz') as archive:
        for entry in archive:
            name = entry.name.removeprefix('./')
            if name == 'docs' or name.startswith('docs/'):
                raise ValueError('Reference tree unexpectedly present in release.')
            if name not in wanted:
                continue
            if name in seen or not entry.isfile() or not 0 < entry.size <= 2 * 1024 * 1024:
                raise ValueError('Invalid review asset inventory.')
            file = archive.extractfile(entry)
            if file is None:
                raise ValueError('Missing review asset inventory.')
            seen[name] = file.read()
    if set(seen) != wanted:
        raise ValueError('Incomplete review asset inventory.')
    manifest = json.loads(seen[MANIFEST])
    fingerprint = digest(json.dumps(manifest, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode())
    if fingerprint != expected_fingerprint or manifest.get('schema') != 1 or manifest.get('target', {}).get('organization') != 'elcomware-studio':
        raise ValueError('Review manifest identity or fingerprint differs.')
    entries = manifest.get('media', [])
    if not isinstance(entries, list) or len(entries) != len(SOURCES):
        raise ValueError('Invalid review asset inventory.')
    roles = set()
    for asset in entries:
        role = asset.get('role')
        source = SOURCES.get(role)
        if source is None or role in roles or asset.get('source') != source:
            raise ValueError('Invalid review asset inventory.')
        data = seen[packaged(source)]
        if asset.get('bytes') != len(data) or asset.get('sha256') != digest(data):
            raise ValueError('Reviewed release asset differs from manifest.')
        roles.add(role)
    return len(roles)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('commit')
    parser.add_argument('artifact', type=Path)
    parser.add_argument('--manifest-sha', required=True)
    parser.add_argument('--architecture', choices=['aarch64', 'x86_64'], default='aarch64')
    args = parser.parse_args()
    if not re.fullmatch(r'[0-9a-f]{40}', args.commit) or not re.fullmatch(r'[0-9a-f]{64}', args.manifest_sha):
        parser.error('Expected exact commit and manifest hashes.')
    check = subprocess.run(
        [str(ROOT / 'deploy/staging/bin/check-release-archive'), args.commit, str(args.artifact)],
        capture_output=True, text=True, check=False,
    )
    if check.returncode != 0 or not re.fullmatch(r'[0-9a-f]{64}', check.stdout.strip()):
        raise SystemExit('Release checksum or exact commit check failed.')
    records = (args.artifact / 'build-manifest.txt').read_text().splitlines()
    if not records or records[-1] != 'Linux ' + args.architecture:
        raise SystemExit('Recorded build architecture does not match requested architecture.')
    try:
        count = verify_review(args.artifact / 'release.tar.gz', args.manifest_sha)
    except (ValueError, TypeError, KeyError, AttributeError, tarfile.TarError, OSError) as failure:
        # Do not emit archive contents or arbitrary filenames.
        if isinstance(failure, ValueError) and str(failure) in {
            'Reference tree unexpectedly present in release.',
            'Invalid review asset inventory.',
            'Missing review asset inventory.',
            'Incomplete review asset inventory.',
            'Review manifest identity or fingerprint differs.',
            'Reviewed release asset differs from manifest.',
        }:
            raise SystemExit(str(failure))
        raise SystemExit('Release review inventory unavailable.')
    print(json.dumps({
        'commit': args.commit,
        'archive_sha256': check.stdout.strip(),
        'recorded_builder_architecture': args.architecture,
        'arm_builder_record': args.architecture == 'aarch64',
        'review_manifest_sha256': args.manifest_sha,
        'verified_review_assets': count,
        'image_host_and_deployment_verified': False,
    }, indent=2))


if __name__ == '__main__':
    main()
