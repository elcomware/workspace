<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Access\AuditTrail;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;
use Modules\Portal\Services\Commerce\Lifecycle\OneUseGenerationRules;

/** Expired execution fence is uncertain, never proof of no output or retry permission. */
final class GenerationAttemptRecovery
{
    public const MAX_RUNNING_MINUTES = 5;

    public function __construct(private readonly AuditTrail $audit) {}

    /** Caller transaction; organization lock first, consistent with all worker transitions. */
    public function markStale(Organization $organization, int $attemptId): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Attempt recovery requires caller transaction.');
        }
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
        $attempt = DB::table('commerce_generation_attempts')->where('organization_id', $organization->id)->where('id', $attemptId)
            ->where('phase', GenerationAttemptPhase::Running->value)->where('started_at', '<=', now()->subMinutes(self::MAX_RUNNING_MINUTES)->format('Y-m-d H:i:s.u'))->lockForUpdate()->first();
        if ($attempt === null || ! OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Running, GenerationAttemptPhase::Uncertain)
            || DB::table('commerce_generation_outputs')->where('organization_id', $organization->id)->where('reservation_id', $attempt->reservation_id)->exists()) {
            return false;
        }
        DB::table('commerce_generation_attempts')->where('id', $attemptId)->where('phase', GenerationAttemptPhase::Running->value)
            ->update(['phase' => GenerationAttemptPhase::Uncertain->value, 'finished_at' => now()->format('Y-m-d H:i:s.u')]);
        $this->audit->record($organization, null, 'commerce.generation.uncertain', 'commerce_entitlement_grant', (int) $attempt->grant_id,
            ['reservation_id' => (int) $attempt->reservation_id]);

        return true;
    }
}
