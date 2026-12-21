<?php

namespace Modules\Media\Console;

use Illuminate\Console\Command;
use Modules\Media\Services\MediaDoctorService;

final class MediaDoctorCommand extends Command
{
    protected $signature = 'media:doctor {--fix : Safely repair symlink, folder paths, renditions, public copies, original placement, default slots and orphan files} {--org= : Limit audit to one organisation ID}';

    protected $description = 'Inspect shared media storage health, per-space usage, orphans, missing files, and broken links';

    public function handle(MediaDoctorService $doctor): int
    {
        $orgOption = $this->option('org');
        $orgId = is_numeric($orgOption) ? (int) $orgOption : null;
        $fix = (bool) $this->option('fix');

        $report = $doctor->diagnose($orgId, $fix);

        $this->info('Media Storage Doctor');
        $this->line('  Symlink (public/storage): '.($report['symlink_ok'] ? 'OK' : 'MISSING'));
        $this->line('  Total items: '.$report['totals']['items']);
        $this->line('  Private storage: '.$this->humanBytes($report['totals']['private_bytes']));
        $this->line('  Public copies:   '.$this->humanBytes($report['totals']['public_bytes']));

        if ($report['spaces'] !== []) {
            $this->newLine();
            $this->table(
                ['Space', 'Key', 'Visibility', 'Items', 'Originals', 'Renditions', 'Published'],
                array_map(fn (array $s): array => [
                    $s['title'],
                    $s['key'],
                    $s['visibility'],
                    $s['items'],
                    $this->humanBytes((int) $s['bytes']),
                    $this->humanBytes((int) $s['rendition_bytes']),
                    $s['published_copies'],
                ], $report['spaces']),
            );
        }

        if ($report['fixed'] !== []) {
            $this->newLine();
            $this->info('Repairs applied:');
            foreach ($report['fixed'] as $line) {
                $this->line('  + '.$line);
            }
        }

        $this->newLine();
        $this->line('  Missing files:       '.count($report['missing_files']));
        $this->line('  Orphan files:        '.count($report['orphan_files']));
        $this->line('  Missing renditions:  '.count($report['missing_renditions']));
        $this->line('  Broken public links: '.count($report['broken_public_links']));
        $this->line('  Bad folder paths:    '.count($report['bad_folder_paths']));
        $p = $report['placement'];
        $this->line('  Static files the library also holds: '.count($p['static_duplicates']));
        $this->line('  Stale public copies:                 '.count($p['stale_copies']));
        $this->line('  Public leaks (private spaces):       '.count($p['public_leaks']));
        $this->line('  Originals off the private disk:      '.count($p['originals_off_private']));
        $this->line('  Originals outside the layout:        '.count($p['noncanonical_originals']));
        $this->line('  Unassigned required slots:           '.count($p['unassigned_slots']));
        $this->line('  Duplicate files within a space:      '.count($p['duplicate_files']));
        foreach (['static_duplicates' => 'static', 'unassigned_slots' => 'slot'] as $key => $label) {
            foreach (array_slice($p[$key], 0, 20) as $line) {
                $this->line("    - {$label}: {$line}");
            }
        }
        foreach ([...$p['stale_copies'], ...$p['public_leaks']] as $row) {
            $this->line("    - {$row['path']}: {$row['reason']}");
        }
        foreach ($p['duplicate_files'] as $row) {
            $this->line("    - duplicate in {$row['library']}: ".implode(' = ', $row['items']));
        }

        if ($report['totals']['issues'] === 0) {
            $this->info('Media storage is healthy.');

            return self::SUCCESS;
        }

        $this->warn('Found '.$report['totals']['issues'].' issue(s). Run with --fix to repair safely.');

        return self::FAILURE;
    }

    private function humanBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / (1024 * 1024), 2).' MB';
    }
}
