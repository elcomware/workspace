<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\GeneratedOutputAccess;
use App\Contracts\Commerce\PrivateGeneratedOutput;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;

/** Select one existing completed output for current verified buyer; never creates, re-renders or infers access. */
final class CurrentGeneratedOutput implements GeneratedOutputAccess
{
    public function __construct(private readonly CurrentGenerationReservation $reservations, private readonly Encrypter $encryption) {}

    public function current(Organization $organization, User $buyer, int $outputId): ?PrivateGeneratedOutput
    {
        if (Auth::guard('web')->id() !== $buyer->id || $outputId < 1 || ! Schema::hasTable('commerce_generation_outputs')) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $outputId): ?PrivateGeneratedOutput {
            $initial = DB::table('commerce_generation_outputs')->where('organization_id', $organization->id)->where('id', $outputId)->first(['grant_id', 'reservation_id']);
            if ($initial === null || ! CommerceEntitlementGrant::query()->where('organization_id', $organization->id)->whereKey((int) $initial->grant_id)->where('buyer_user_id', $buyer->id)->exists()) {
                return null;
            }
            $scope = $this->reservations->lock($organization, (int) $initial->reservation_id, '');
            if ($scope === null || $scope->buyerUserId !== $buyer->id || $scope->grantId !== (int) $initial->grant_id) {
                return null;
            }
            $attempt = DB::table('commerce_generation_attempts')->where('organization_id', $organization->id)->where('grant_id', $scope->grantId)
                ->where('reservation_id', $scope->reservationId)->where('phase', GenerationAttemptPhase::Completed->value)->lockForUpdate()->first();
            $output = $attempt === null ? null : DB::table('commerce_generation_outputs')->where('organization_id', $organization->id)
                ->where('grant_id', $scope->grantId)->where('reservation_id', $scope->reservationId)->where('attempt_id', $attempt->id)->where('id', $outputId)->lockForUpdate()->first();
            if ($output === null || $output->purged_at !== null || ! is_string($output->encrypted_bytes) || strlen($output->encrypted_bytes) > 32768
                || $output->format !== 'html' || $scope->format !== $output->format || (int) $output->byte_count < 1 || (int) $output->byte_count > 8192
                || CarbonImmutable::parse((string) $output->expires_at)->lte(now())
                || CarbonImmutable::parse((string) $output->expires_at)->format('U.u') !== CarbonImmutable::parse($scope->expiresAt)->format('U.u')) {
                return null;
            }
            try {
                $bytes = $this->encryption->decrypt($output->encrypted_bytes, false);
            } catch (DecryptException) {
                return null;
            }
            if (! is_string($bytes) || strlen($bytes) !== (int) $output->byte_count || ! hash_equals((string) $output->sha256, hash('sha256', $bytes))) {
                return null;
            }

            return new PrivateGeneratedOutput($outputId, $scope->orderId, $scope->grantId, $scope->format, (string) $output->sha256, (int) $output->byte_count, $bytes);
        });
    }
}
