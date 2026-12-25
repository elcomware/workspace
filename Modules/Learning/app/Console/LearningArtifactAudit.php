<?php

namespace Modules\Learning\Console;

use App\Models\Organization;
use Illuminate\Console\Command;
use Modules\Learning\Models\LearningAttemptEvidence;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Services\PrivateLearningArtifacts;
use Throwable;

final class LearningArtifactAudit extends Command
{
    protected $signature = 'learning:artifact-audit {--org= : Limit to one organization ID}';

    protected $description = 'Read-only aggregate integrity audit of private learning credentials and stored evidence files.';

    public function handle(PrivateLearningArtifacts $artifacts): int
    {
        $value = $this->option('org');
        if ($value !== null && (! ctype_digit($value) || (int) $value < 1)) {
            $this->error('Invalid organization ID.');

            return self::FAILURE;
        }
        $counts = ['Credentials' => ['valid' => 0, 'missing' => 0, 'corrupt' => 0, 'unavailable' => 0], 'Evidence' => ['valid' => 0, 'missing' => 0, 'corrupt' => 0, 'unavailable' => 0]];
        try {
            $credentials = LearningCredential::query();
            $evidence = LearningAttemptEvidence::query();
            if ($value !== null) {
                if (! Organization::query()->whereKey((int) $value)->exists()) {
                    $this->error('Unknown organization ID.');

                    return self::FAILURE;
                }
                $credentials->where('organization_id', (int) $value);
                $evidence->where('organization_id', (int) $value);
            }
            $pending = (clone $credentials)->where('state', 'pending')->count();
            $failed = (clone $credentials)->where('state', 'failed')->count();
            $credentials->where('state', 'ready')->select(['id', 'organization_id', 'reference', 'storage_key', 'bytes', 'checksum'])->chunkById(100, function ($rows) use ($artifacts, &$counts): void {
                foreach ($rows as $row) {
                    $counts['Credentials'][$artifacts->credential($row)['status']]++;
                }
            });
            $evidence->select(['id', 'organization_id', 'attempt_id', 'public_key', 'mime', 'storage_key', 'bytes', 'checksum'])->chunkById(100, function ($rows) use ($artifacts, &$counts): void {
                foreach ($rows as $row) {
                    $counts['Evidence'][$artifacts->evidence($row)['status']]++;
                }
            });
        } catch (Throwable) {
            $this->error('Learning artifact audit unavailable.');

            return self::FAILURE;
        }
        $this->line('Credentials pending: '.$pending);
        $this->line('Credentials failed: '.$failed);
        $problems = $failed;
        foreach ($counts as $label => $statuses) {
            foreach ($statuses as $status => $count) {
                $this->line($label.' '.$status.': '.$count);
                if ($status !== 'valid') {
                    $problems += $count;
                }
            }
        }

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
