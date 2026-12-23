<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\StrategicPlan;

/** Immutable, internally authorized release of a coherent, closed-year evidence snapshot. */
final class PublishB4wCompany
{
    public function __construct(
        private readonly AccessControl $authorization,
        private readonly B4wCompanyEpoch $epoch,
        private readonly B4wCompanyEvidence $evidence,
        private readonly AuditTrail $audit,
    ) {}

    /** Internal foundation interface; the HTTP boundary only accepts reviewed tokens. */
    public function handle(Organization $org, Membership $actor, int $planId, int $year, int $versionId, ?int $expectedPublicationId, string $reason): int
    {
        return $this->publish($org, $actor, $planId, $year, $versionId, $expectedPublicationId, $reason, null);
    }

    public function handleReviewed(Organization $org, Membership $actor, int $planId, #[\SensitiveParameter] string $token, string $reason): int
    {
        $review = app(B4wCompanyReviewToken::class)->open($token, $org->id, $actor->id, $planId);

        return $this->publish($org, $actor, $planId, $review['year'], $review['version'], $review['prior'], $reason, $review);
    }

    /** @param array{year:int,version:int,prior:?int,expires:int,digest:string}|null $review */
    private function publish(Organization $org, Membership $actor, int $planId, int $year, int $versionId, ?int $expectedPublicationId, string $reason, ?array $review): int
    {
        if ($year < 1900 || $year > 9999 || now()->toDateString() <= $year.'-12-31' || ! mb_check_encoding($reason, 'UTF-8')
            || str_contains($reason, chr(0)) || trim($reason) === '' || mb_strlen(trim($reason)) > 500) {
            $this->invalid('Publish a closed reporting year with a recorded reason.');
        }
        if (DB::transactionLevel() !== 0) {
            $this->invalid('Publish outside an existing transaction.');
        }

        try {
            return DB::transaction(function () use ($org, $actor, $planId, $year, $versionId, $expectedPublicationId, $reason, $review): int {
                if (DB::getDriverName() === 'pgsql') {
                    // One coherent MVCC snapshot, including every numeric query.
                    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                    DB::statement("SET LOCAL lock_timeout = '5s'");
                    DB::statement("SET LOCAL statement_timeout = '20s'");
                }
                $started = now()->toIso8601String();
                $manager = $this->authorization->lockGlobalPermission($org, $actor, 'strategy.manage');
                StrategicPlan::query()->where('organization_id', $org->id)->whereKey($planId)->lockForUpdate()->firstOrFail();
                $this->epoch->bump($org->id, $planId, $year);
                $current = B4wCompanyVersion::query()->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->orderByDesc('revision')->first();
                if ($current === null || $current->id !== $versionId) {
                    $this->invalid('Choose the current company rules.');
                }
                if ($review === null && $current->presentation_policy !== null) {
                    $this->invalid('Review the scorecard before publishing.');
                }
                $previous = B4wCompanyPublication::query()->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->orderByDesc('revision')->first();
                if ($previous?->id !== $expectedPublicationId) {
                    $this->invalid('The publication changed. Refresh and try again.');
                }
                $snapshot = $this->evidence->capture($org, $manager, $versionId);
                if (! $snapshot['anchor_coverage']['complete']) {
                    $this->invalid('Review the annual anchor coverage before publishing.');
                }
                if ($snapshot['score']['score'] === null || $snapshot['coverage']['known_indicators'] !== $snapshot['coverage']['configured_indicators']) {
                    $this->invalid('Complete the configured evidence before publishing.');
                }
                // A locked positive witness cannot be revoked before commit;
                // wall-clock expiry can still occur and is checked again.
                $manager = $this->authorization->lockGlobalPermission($org, $actor, 'strategy.manage');
                if ($review !== null) {
                    B4wCompanyReviewToken::current($review['expires']);
                    if (($snapshot['five_point']['method'] ?? null) !== B4wFivePointPresentation::METHOD || ($snapshot['five_point']['attainment_level'] ?? null) === null || ! hash_equals($review['digest'], B4wCompanyReviewToken::digest($snapshot))) {
                        B4wCompanyReviewToken::stale();
                    }
                }
                $revision = ($previous->revision ?? 0) + 1;
                $publication = B4wCompanyPublication::query()->create([
                    'organization_id' => $org->id, 'plan_id' => $planId, 'year' => $year, 'version_id' => $versionId, 'revision' => $revision,
                    'previous_id' => $expectedPublicationId, 'published_by' => $manager->id, 'reason' => trim($reason),
                    'snapshot' => $snapshot + ['capture_started_at' => $started, 'capture_semantics' => 'transaction_snapshot'],
                ]);
                $this->audit->record($org, $manager, 'strategy.b4w.company_published', 'b4w_company_publication', $publication->id, [
                    'plan_id' => $planId, 'year' => $year, 'revision' => $revision, 'version_id' => $versionId,
                ]);

                return $publication->id;
            }, 3);
        } catch (QueryException $error) {
            if (in_array((string) $error->getCode(), ['40001', '40P01', '55P03', '57014', '23505'], true)) {
                $this->invalid('The publication changed or is busy. Refresh and try again.');
            }
            throw $error;
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['publication' => __($message)]);
    }
}
