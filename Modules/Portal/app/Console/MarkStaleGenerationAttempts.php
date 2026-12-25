<?php

namespace Modules\Portal\Console;

use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Services\Commerce\GenerationAttemptRecovery;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;

final class MarkStaleGenerationAttempts extends Command
{
    protected $signature = 'commerce:mark-stale-generation-attempts';

    protected $description = 'Mark expired running generation fences uncertain; never dispatch or retry.';

    public function handle(GenerationAttemptRecovery $recovery): int
    {
        if (! Schema::hasTable('commerce_generation_attempts')) {
            return self::SUCCESS;
        }
        $attempts = DB::table('commerce_generation_attempts')->where('phase', GenerationAttemptPhase::Running->value)
            ->where('started_at', '<=', now()->subMinutes(GenerationAttemptRecovery::MAX_RUNNING_MINUTES)->format('Y-m-d H:i:s.u'))
            ->orderBy('started_at')->orderBy('id')->limit(500)->get(['id', 'organization_id']);
        $count = 0;
        foreach ($attempts as $attempt) {
            $organization = Organization::query()->find((int) $attempt->organization_id);
            if ($organization !== null && DB::transaction(fn () => $recovery->markStale($organization, (int) $attempt->id))) {
                $count++;
            }
        }
        $this->info("Marked {$count} stale generation attempt(s) uncertain.");

        return self::SUCCESS;
    }
}
