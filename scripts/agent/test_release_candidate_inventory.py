"""Test production release inventory without building or deploying an image."""
import hashlib
import json
import subprocess
import tarfile
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CHECK = ROOT / 'deploy/production/bin/check-release-candidate.py'
MANIFEST = 'deploy/production/content-review/manifest.json'
REFERENCE = 'deploy/production/content-review/release-assets/'
SHA = '1' * 40


class ReleaseInventoryTest(unittest.TestCase):
    def make_fixture(self, target: Path, *, omit: str | None = None):
        review = json.loads((ROOT / MANIFEST).read_text())
        fingerprint = hashlib.sha256(json.dumps(review, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode()).hexdigest()
        with tarfile.open(target / 'release.tar.gz', 'w:gz') as archive:
            archive.add(ROOT / MANIFEST, arcname='./' + MANIFEST)
            for asset in review['media']:
                if asset['role'] == omit:
                    continue
                source = asset['source']
                path = REFERENCE + Path(source).name if source.startswith('docs/') else source
                archive.add(ROOT / source, arcname='./' + path)
        (target / 'build-manifest.txt').write_text(f'commit={SHA}\ntree={"2" * 40}\nLinux x86_64\n')
        (target / 'SHA256SUMS').write_text(''.join(
            f'{hashlib.sha256((target / name).read_bytes()).hexdigest()}  {name}\n'
            for name in ('release.tar.gz', 'build-manifest.txt')
        ))
        return fingerprint

    def invoke(self, target: Path, fingerprint: str, architecture='aarch64'):
        return subprocess.run(
            ['python3', str(CHECK), SHA, str(target), '--manifest-sha', fingerprint, '--architecture', architecture],
            capture_output=True, text=True, check=False,
        )

    def test_x86_fixture_is_explicitly_not_arm_and_validates_all_eight(self):
        with tempfile.TemporaryDirectory() as d:
            target = Path(d)
            fingerprint = self.make_fixture(target)
            local = self.invoke(target, fingerprint, 'x86_64')
            self.assertEqual(local.returncode, 0, local.stderr)
            result = json.loads(local.stdout)
            self.assertEqual(result['recorded_builder_architecture'], 'x86_64')
            self.assertEqual(result['verified_review_assets'], 8)
            self.assertFalse(result['arm_builder_record'])
            arm = self.invoke(target, fingerprint)
            self.assertNotEqual(arm.returncode, 0)

    def test_valid_archive_checksum_does_not_hide_missing_review_asset(self):
        with tempfile.TemporaryDirectory() as d:
            target = Path(d)
            fingerprint = self.make_fixture(target, omit='brand-logo')
            result = self.invoke(target, fingerprint, 'x86_64')
            self.assertNotEqual(result.returncode, 0)
            self.assertIn('review asset inventory', result.stderr)


if __name__ == '__main__':
    unittest.main()
