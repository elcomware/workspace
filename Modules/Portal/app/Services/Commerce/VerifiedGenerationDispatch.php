<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\GenerationDispatch;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Jobs\GenerateReservedOutputJob;

/** Explicit buyer request after canonical reservation. No implicit browser rendering or payment. */
final class VerifiedGenerationDispatch implements GenerationDispatch
{
    public function __construct(private readonly CurrentGenerationReservation $reservations, private readonly GenerationPayloadAuthority $payloads) {}

    public function available(): bool
    {
        return config('workspace.commerce_generation_dispatch') === true && in_array(config('queue.default'), ['redis', 'database'], true);
    }

    public function request(Organization $organization, User $buyer, int $reservationId): bool
    {
        if (! $this->available() || Auth::guard('web')->id() !== $buyer->id) {
            return false;
        }

        return DB::transaction(function () use ($organization, $buyer, $reservationId): bool {
            $scope = $this->reservations->lock($organization, $reservationId, '');
            if ($scope === null || $scope->buyerUserId !== $buyer->id
                || DB::table('commerce_generation_attempts')->where('organization_id', $organization->id)->where('reservation_id', $reservationId)->exists()) {
                return false;
            }
            $payload = $this->payloads->lock($organization->id, $buyer->id, $scope->orderId, $scope->lineId, $scope->payloadId);
            if ($payload === null || $payload->organizationId !== $organization->id || $payload->buyerUserId !== $buyer->id
                || $payload->orderId !== $scope->orderId || $payload->lineId !== $scope->lineId || $payload->payloadId !== $scope->payloadId
                || $payload->capabilityKey !== $scope->capabilityKey || $payload->capabilityVersion !== $scope->capabilityVersion
                || $payload->format !== $scope->format || ! hash_equals($payload->digest, $scope->payloadDigest)) {
                return false;
            }
            // At-least-once queue delivery is safe: the actual worker can claim only one durable attempt.
            GenerateReservedOutputJob::dispatch($organization->id, $reservationId)->afterCommit();

            return true;
        });
    }
}
