<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\GeneratedOutputBytes;
use App\Contracts\Commerce\GenerationExecutionAuthority;
use App\Contracts\Commerce\GenerationExecutionWitness;
use App\Contracts\Commerce\GenerationOutputRenderer;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;
use Modules\Portal\Services\Commerce\Lifecycle\OneUseGenerationRules;
use Throwable;

/** Internal worker entry (called outside a financial transaction); no route, scheduler, job dispatch or arbitrary bytes. */
final class GenerateReservedOutput
{
    public function __construct(private readonly CurrentGenerationReservation $reservations, private readonly GenerationExecutionAuthority $execution,
        private readonly GenerationOutputRenderer $renderer, private readonly Encrypter $encryption, private readonly AuditTrail $audit, private readonly GenerationAttemptRecovery $recovery) {}

    public function handle(Organization $organization, int $reservationId): ?GenerationOutputReceipt
    {
        $claim = $this->claim($organization, $reservationId);
        if (! $claim instanceof GenerationExecutionWitness) {
            return $claim;
        }
        try {
            // Renderer opens a bounded input-witness transaction, closes it before computing pure bytes.
            $output = $this->renderer->render($organization->id, $reservationId, $claim->executionId);
            if ($output === null || $output->format !== $claim->format || ! hash_equals($claim->payloadDigest, $output->payloadDigest)
                || $output->format !== 'html' || strlen($output->bytes) < 1 || strlen($output->bytes) > 8192) {
                $this->finishWithoutOutput($organization, $claim, GenerationAttemptPhase::ConfirmedNoOutput);

                return null;
            }
            $receipt = $this->commitOutput($organization, $claim, $output);
            if ($receipt === null) {
                $this->finishWithoutOutput($organization, $claim, GenerationAttemptPhase::ConfirmedNoOutput);
            }

            return $receipt;
        } catch (Throwable) {
            // Never log a payload, renderer input or exception text. Ambiguous attempt cannot retry automatically.
            $this->finishWithoutOutput($organization, $claim, GenerationAttemptPhase::Uncertain);

            return null;
        }
    }

    private function claim(Organization $organization, int $reservationId): GenerationExecutionWitness|GenerationOutputReceipt|null
    {
        return DB::transaction(function () use ($organization, $reservationId): GenerationExecutionWitness|GenerationOutputReceipt|null {
            $executionId = (string) Str::uuid();
            $scope = $this->reservations->lock($organization, $reservationId, $executionId);
            if ($scope === null) {
                return null;
            }
            $attempt = DB::table('commerce_generation_attempts')->where('organization_id', $organization->id)
                ->where('reservation_id', $reservationId)->where('grant_id', $scope->grantId)->lockForUpdate()->first();
            if ($attempt !== null) {
                if ($attempt->phase === GenerationAttemptPhase::Running->value) {
                    $this->recovery->markStale($organization, (int) $attempt->id);

                    return null;
                }
                if ($attempt->phase !== GenerationAttemptPhase::Completed->value) {
                    return null;
                }
                $saved = DB::table('commerce_generation_outputs')->where('organization_id', $organization->id)->where('grant_id', $scope->grantId)
                    ->where('reservation_id', $reservationId)->where('attempt_id', $attempt->id)->whereNull('purged_at')->whereNotNull('encrypted_bytes')
                    ->where('expires_at', '>', now()->format('Y-m-d H:i:s.u'))->first(['id']);

                return $saved === null ? null : new GenerationOutputReceipt((int) $saved->id, $reservationId, $scope->grantId);
            }
            if (! OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Reserved, GenerationAttemptPhase::Running)) {
                return null;
            }
            DB::table('commerce_generation_attempts')->insert(['organization_id' => $organization->id, 'grant_id' => $scope->grantId,
                'reservation_id' => $reservationId, 'execution_id' => $executionId, 'phase' => GenerationAttemptPhase::Running->value,
                'started_at' => now()->format('Y-m-d H:i:s.u')]);

            return $scope;
        });
    }

    private function commitOutput(Organization $organization, GenerationExecutionWitness $claim, #[\SensitiveParameter] GeneratedOutputBytes $output): ?GenerationOutputReceipt
    {
        $encrypted = $this->encryption->encrypt($output->bytes, false);
        $sha = hash('sha256', $output->bytes);
        $count = strlen($output->bytes);

        return DB::transaction(function () use ($organization, $claim, $output, $encrypted, $sha, $count): ?GenerationOutputReceipt {
            $current = $this->execution->lock($organization->id, $claim->reservationId, $claim->executionId);
            if ($current === null || $current->grantId !== $claim->grantId || ! hash_equals($current->snapshotDigest, $claim->snapshotDigest)
                || ! hash_equals($current->payloadDigest, $output->payloadDigest) || $current->format !== $output->format
                || ! $this->renderer->stillValid($organization->id, $claim->reservationId, $claim->executionId, $output->payloadDigest)
                || ! OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Running, GenerationAttemptPhase::Completed)) {
                return null;
            }
            $attempt = DB::table('commerce_generation_attempts')->where('organization_id', $organization->id)->where('reservation_id', $claim->reservationId)
                ->where('grant_id', $claim->grantId)->where('execution_id', $claim->executionId)->where('phase', GenerationAttemptPhase::Running->value)->lockForUpdate()->first();
            if ($attempt === null) {
                return null;
            }
            $now = now()->format('Y-m-d H:i:s.u');
            $expires = CarbonImmutable::parse($current->expiresAt)->format('Y-m-d H:i:s.u');
            if ($expires <= $now) {
                return null;
            }
            $id = DB::table('commerce_generation_outputs')->insertGetId(['organization_id' => $organization->id, 'grant_id' => $claim->grantId,
                'reservation_id' => $claim->reservationId, 'attempt_id' => $attempt->id, 'format' => $current->format, 'sha256' => $sha,
                'byte_count' => $count, 'encrypted_bytes' => $encrypted, 'created_at' => $now, 'expires_at' => $expires]);
            $changed = DB::table('commerce_generation_attempts')->where('id', $attempt->id)->where('execution_id', $claim->executionId)->where('phase', GenerationAttemptPhase::Running->value)
                ->update(['phase' => GenerationAttemptPhase::Completed->value, 'finished_at' => $now]);
            if ($changed !== 1) {
                throw new LogicException('Generation output fence changed.');
            }
            $this->audit->record($organization, null, 'commerce.generation.completed', 'commerce_entitlement_grant', $claim->grantId,
                ['reservation_id' => $claim->reservationId, 'output_id' => $id]);

            return new GenerationOutputReceipt($id, $claim->reservationId, $claim->grantId);
        });
    }

    private function finishWithoutOutput(Organization $organization, GenerationExecutionWitness $claim, GenerationAttemptPhase $phase): void
    {
        DB::transaction(function () use ($organization, $claim, $phase): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $attempt = DB::table('commerce_generation_attempts')->where('organization_id', $organization->id)->where('reservation_id', $claim->reservationId)
                ->where('grant_id', $claim->grantId)->where('execution_id', $claim->executionId)->where('phase', GenerationAttemptPhase::Running->value)->lockForUpdate()->first();
            if ($attempt === null || ! OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Running, $phase)
                || DB::table('commerce_generation_outputs')->where('organization_id', $organization->id)->where('reservation_id', $claim->reservationId)->exists()) {
                return;
            }
            DB::table('commerce_generation_attempts')->where('id', $attempt->id)->where('phase', GenerationAttemptPhase::Running->value)
                ->update(['phase' => $phase->value, 'finished_at' => now()->format('Y-m-d H:i:s.u')]);
            $this->audit->record($organization, null, 'commerce.generation.'.$phase->value, 'commerce_entitlement_grant', $claim->grantId,
                ['reservation_id' => $claim->reservationId]);
        });
    }
}
