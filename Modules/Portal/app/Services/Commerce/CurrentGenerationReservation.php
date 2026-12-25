<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\GenerationExecutionWitness;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;
use Modules\Portal\Services\Commerce\Lifecycle\LocalEntitlementState;

/** Resolve durable reservation and current exact grant before attempt/renderer authority. */
final class CurrentGenerationReservation
{
    public function __construct(private readonly EntitlementAuthority $authority, private readonly EntitlementRestrictionHistory $history) {}

    public function lock(Organization $organization, int $reservationId, string $executionId): ?GenerationExecutionWitness
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Generation reservation scope requires caller transaction.');
        }
        if ($reservationId < 1 || ! Schema::hasTable('commerce_generation_reservations') || ! Schema::hasTable('commerce_generation_attempts')) {
            return null;
        }
        $scope = DB::table('commerce_generation_reservations')->where('organization_id', $organization->id)->where('id', $reservationId)->first(['grant_id']);
        $initial = $scope === null ? null : CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->whereKey((int) $scope->grant_id)->first(['id', 'order_id']);
        if ($initial === null) {
            return null;
        }
        $facts = $this->authority->lock($organization, $initial->order_id, metadataOnly: true);
        if ($facts === null || $facts->fulfilment !== FulfilmentKind::Generation || $facts->accepted->generationQuota !== 1
            || $facts->accepted->capability === null || $facts->accepted->outputFormat !== 'html' || $facts->window->expiresAt === null) {
            return null;
        }
        $grant = CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->whereKey($initial->id)->lockForUpdate()->first();
        if ($grant === null || ! EntitlementGrantFacts::matches($grant, $facts)) {
            return null;
        }
        $state = $this->history->read($grant);
        if ($state === null || $facts->window->localStateAt(now()->toDateTimeImmutable(), $state['restrictions']) !== LocalEntitlementState::WindowOpen) {
            return null;
        }
        $reservation = DB::table('commerce_generation_reservations')->where('organization_id', $organization->id)->where('grant_id', $grant->id)->where('id', $reservationId)->lockForUpdate()->first();
        if ($reservation === null || $reservation->phase !== GenerationAttemptPhase::Reserved->value
            || $reservation->capability_key !== $facts->accepted->capability->key || $reservation->capability_version !== $facts->accepted->capability->version
            || $reservation->output_format !== $facts->accepted->outputFormat || ! preg_match('/^[a-f0-9]{64}$/D', (string) $reservation->payload_digest)) {
            return null;
        }

        return new GenerationExecutionWitness($organization->id, $facts->accepted->buyerUserId, $grant->order_id, $grant->line_id,
            $grant->id, $reservationId, $executionId, (string) $reservation->payload_id, (string) $reservation->payload_digest, $facts->accepted->snapshotDigest,
            (string) $reservation->capability_key, (string) $reservation->capability_version, (string) $reservation->output_format,
            $facts->window->expiresAt->format('Y-m-d\TH:i:s.u\Z'));
    }
}
