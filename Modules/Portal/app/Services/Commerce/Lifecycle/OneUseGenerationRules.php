<?php

namespace Modules\Portal\Services\Commerce\Lifecycle;

/** Pure decision table. Caller resolves exact request identity and payload, live authority and durable reservation under lock. */
final class OneUseGenerationRules
{
    public static function decideRequest(?GenerationAttemptPhase $current, bool $sameRequest, bool $samePayload): OneUseRequestDisposition
    {
        if ($current === null) {
            return OneUseRequestDisposition::ReservationCandidate;
        }
        if (! $sameRequest || ! $samePayload) {
            return OneUseRequestDisposition::Conflict;
        }

        return match ($current) {
            GenerationAttemptPhase::Reserved, GenerationAttemptPhase::Running, GenerationAttemptPhase::Completed => OneUseRequestDisposition::ReturnExisting,
            GenerationAttemptPhase::Uncertain => OneUseRequestDisposition::ReviewRequired,
            GenerationAttemptPhase::ConfirmedNoOutput => OneUseRequestDisposition::RetrySameCandidate,
        };
    }

    /**
     * Legality only, not proof of outcome: confirmed no-output and completed require their actual witnesses.
     * Ambiguous attempts require independent review, not an ordinary worker transition.
     */
    public static function workerTransitionAllowed(GenerationAttemptPhase $from, GenerationAttemptPhase $to): bool
    {
        return match ($from) {
            GenerationAttemptPhase::Reserved => in_array($to, [GenerationAttemptPhase::Running, GenerationAttemptPhase::ConfirmedNoOutput], true),
            GenerationAttemptPhase::Running => in_array($to, [GenerationAttemptPhase::Uncertain, GenerationAttemptPhase::ConfirmedNoOutput, GenerationAttemptPhase::Completed], true),
            GenerationAttemptPhase::Uncertain, GenerationAttemptPhase::ConfirmedNoOutput, GenerationAttemptPhase::Completed => false,
        };
    }
}
