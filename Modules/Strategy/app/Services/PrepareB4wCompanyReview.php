<?php

namespace Modules\Strategy\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\StrategicPlan;

/** Prepares the exact evidence the manager must read before confirming an issue. */
final class PrepareB4wCompanyReview
{
    public function __construct(private readonly B4wAnnualPlans $authorization, private readonly B4wCompanyEvidence $evidence, private readonly B4wCompanyScorecardView $view, private readonly B4wCompanyReviewToken $tokens) {}

    /** @return array{assessment:array<string,mixed>,token:string,previousRevision:?int} */
    public function handle(Organization $org, Membership $actor, int $plan, int $year): array
    {
        $manager = $this->authorization->manager($org, $actor);
        if ($year < 1900 || $year > 9999 || now()->toDateString() <= $year.'-12-31' || DB::transactionLevel() !== 0) {
            $this->invalid('Review a closed reporting year.');
        }
        $result = DB::transaction(function () use ($org, $manager, $plan, $year): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                DB::statement("SET LOCAL statement_timeout = '20s'");
            }
            StrategicPlan::query()->where('organization_id', $org->id)->whereKey($plan)->firstOrFail();
            $version = B4wCompanyVersion::query()->where('organization_id', $org->id)->where('plan_id', $plan)->where('year', $year)->orderByDesc('revision')->first();
            if ($version === null || $version->presentation_policy === null) {
                $this->invalid('Record the annual attainment thresholds before review.');
            }
            $prior = B4wCompanyPublication::query()->where('organization_id', $org->id)->where('plan_id', $plan)->where('year', $year)->orderByDesc('revision')->first();
            $capture = $this->evidence->capture($org, $manager, $version->id);
            if (! $capture['anchor_coverage']['complete'] || $capture['coverage']['known_indicators'] !== $capture['coverage']['configured_indicators'] || ($capture['five_point']['attainment_level'] ?? null) === null) {
                $this->invalid('Complete the configured evidence before publishing.');
            }

            return ['assessment' => $this->view->project($capture), 'token' => $this->tokens->seal($org->id, $manager->id, $plan, $year, $version->id, $prior?->id, B4wCompanyReviewToken::digest($capture)), 'previousRevision' => $prior?->revision];
        });
        $this->authorization->manager($org, $actor);

        return $result;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['publication' => __($message)]);
    }
}
