<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\GenerationExecutionAuthority;
use App\Contracts\Commerce\GenerationExecutionWitness;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;

final class CurrentGenerationExecution implements GenerationExecutionAuthority
{
    public function __construct(private readonly CurrentGenerationReservation $reservations) {}

    public function lock(int $organizationId, int $reservationId, string $executionId): ?GenerationExecutionWitness
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Generation execution requires caller transaction.');
        }
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $executionId)) {
            return null;
        }
        $org = Organization::query()->find($organizationId);
        $witness = $org === null ? null : $this->reservations->lock($org, $reservationId, $executionId);
        if ($witness === null) {
            return null;
        }
        $attempt = DB::table('commerce_generation_attempts')->where('organization_id', $organizationId)->where('reservation_id', $reservationId)
            ->where('grant_id', $witness->grantId)->where('execution_id', $executionId)->lockForUpdate()->first();

        return $attempt !== null && $attempt->phase === GenerationAttemptPhase::Running->value
            && CarbonImmutable::parse((string) $attempt->started_at)->addMinutes(GenerationAttemptRecovery::MAX_RUNNING_MINUTES)->gt(now()) ? $witness : null;
    }
}
