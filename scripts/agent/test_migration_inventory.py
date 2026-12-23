"""Read-only migration comparison tests on a disposable Git fixture."""
import json
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CHECK = ROOT / 'deploy/production/bin/migration-inventory.py'


class MigrationInventoryTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.repo = Path(self.temp.name)
        self.git('init', '-q')
        self.git('config', 'user.name', 'Synthetic fixture')
        self.git('config', 'user.email', 'fixture@example.invalid')
        self.file = self.repo / 'database/migrations/001_create.php'
        self.file.parent.mkdir(parents=True)
        self.file.write_text('first migration')
        self.git('add', '.')
        self.git('commit', '-qm', 'fixture first')
        self.first = self.git('rev-parse', 'HEAD').strip()

    def tearDown(self):
        self.temp.cleanup()

    def git(self, *args):
        return subprocess.check_output(['git', *args], cwd=self.repo, text=True)

    def candidate(self, *args):
        return subprocess.run(['python3', str(CHECK), '--repository', str(self.repo), *args], capture_output=True, text=True)

    def test_first_release_lists_migrations_without_claiming_rollback(self):
        result = self.candidate(self.first, '--first-release')
        self.assertEqual(result.returncode, 0, result.stderr)
        summary = json.loads(result.stdout)
        self.assertEqual(summary['new_migrations'], ['database/migrations/001_create.php'])
        self.assertIsNone(summary['schema_rollback_compatible'])

    def test_comparison_flags_modified_migrations_and_lists_additions(self):
        self.file.write_text('edited existing migration')
        new = self.repo / 'Modules/Example/database/migrations/002_add.php'
        new.parent.mkdir(parents=True)
        new.write_text('new migration')
        (self.repo / 'ordinary.txt').write_text('ignore')
        self.git('add', '.')
        self.git('commit', '-qm', 'fixture next')
        second = self.git('rev-parse', 'HEAD').strip()
        result = self.candidate(second, '--previous', self.first)
        self.assertEqual(result.returncode, 2, result.stderr)
        summary = json.loads(result.stdout)
        self.assertEqual(summary['new_migrations'], ['Modules/Example/database/migrations/002_add.php'])
        self.assertEqual(summary['changed_existing_migrations'], [{'status': 'M', 'path': 'database/migrations/001_create.php'}])
        self.assertIsNone(summary['schema_rollback_compatible'])


if __name__ == '__main__':
    unittest.main()
