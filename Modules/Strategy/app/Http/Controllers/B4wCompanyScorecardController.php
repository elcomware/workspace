<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wAnnualPlans;
use Modules\Strategy\Services\B4wCompanyEvidence;
use Modules\Strategy\Services\B4wCompanyPublicationMovement;
use Modules\Strategy\Services\B4wCompanyScorecardView;
use Symfony\Component\HttpFoundation\Response;

final class B4wCompanyScorecardController
{
    public function __invoke(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization, B4wCompanyEvidence $evidence, B4wCompanyScorecardView $view, B4wCompanyPublicationMovement $comparison): Response
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);
        $member = $authorization->manager($organization, $actor);

        $x = $request->query->all();
        $yearInput = $x['year'] ?? null;
        $preview = $x['preview'] ?? null;
        $publicationId = $x['publication'] ?? null;
        $compareId = $x['compare_publication'] ?? null;
        abort_unless(is_string($yearInput) && preg_match('/^[0-9]{4}$/D', $yearInput) === 1 && (int) $yearInput >= 1900
            && ($preview === null || $preview === '1')
            && ($publicationId === null || (is_string($publicationId) && preg_match('/^[1-9][0-9]{0,17}$/D', $publicationId) === 1 && $preview === null))
            && ($compareId === null || (is_string($compareId) && preg_match('/^[1-9][0-9]{0,17}$/D', $compareId) === 1 && $publicationId !== null)), 422);
        $year = (int) $yearInput;
        $planRow = StrategicPlan::query()->where('organization_id', $organization->id)->whereKey((int) $plan)->firstOrFail();
        $versions = B4wCompanyVersion::query()->where('organization_id', $organization->id)->where('plan_id', $planRow->id);
        $annualYears = AnnualPlan::query()->where('organization_id', $organization->id)->where('plan_id', $planRow->id)->select('year')->distinct()->orderByDesc('year')->limit(30)->pluck('year');
        $years = (clone $versions)->select('year')->distinct()->orderByDesc('year')->limit(30)->pluck('year')->merge($annualYears)->push($year)->map(static fn (mixed $v): int => (int) $v)->unique()->sortDesc()->values()->all();
        $current = (clone $versions)->where('year', $year)->orderByDesc('revision')->first();
        $planPublications = B4wCompanyPublication::query()->where('organization_id', $organization->id)->where('plan_id', $planRow->id);
        $publications = (clone $planPublications)->where('year', $year);
        $history = (clone $publications)->orderByDesc('revision')->limit(20)->get(['id', 'revision'])->map(static fn (B4wCompanyPublication $row): array => ['id' => $row->id, 'revision' => $row->revision])->values()->all();

        $publication = null;
        if (isset($x['publication'])) {
            $publication = (clone $publications)->whereKey((int) $x['publication'])->firstOrFail();
        } elseif (($x['preview'] ?? null) !== '1') {
            $publication = (clone $publications)->orderByDesc('revision')->first();
        }
        $priorYears = [];
        $annualComparison = null;
        if ($publication !== null) {
            $earlier = (clone $planPublications)->where('year', '<', $year);
            $selected = $compareId === null ? null : (clone $earlier)->whereKey((int) $compareId)->firstOrFail();
            $priorYears = (clone $earlier)->whereNotExists(function (Builder $newer): void {
                $newer->selectRaw('1')->from('b4w_company_publications as newer')
                    ->whereColumn('newer.organization_id', 'b4w_company_publications.organization_id')
                    ->whereColumn('newer.plan_id', 'b4w_company_publications.plan_id')
                    ->whereColumn('newer.year', 'b4w_company_publications.year')
                    ->whereColumn('newer.revision', '>', 'b4w_company_publications.revision');
            })->orderByDesc('year')->limit(20)->get(['id', 'year', 'revision'])
                ->map(static fn (B4wCompanyPublication $row): array => ['id' => $row->id, 'year' => $row->year, 'revision' => $row->revision])->all();

            if ($selected !== null) {
                $annualComparison = [
                    'state' => 'unverified',
                    'current' => $this->summary($publication),
                    'prior' => $this->summary($selected),
                ];
            }
        }
        $assessment = $publication !== null ? $publication->snapshot : ($current === null ? null : $evidence->capture($organization, $member, $current->id));
        $prior = $publication !== null && $publication->getAttribute('previous_id') !== null
            ? (clone $publications)->whereKey((int) $publication->getAttribute('previous_id'))->first() : null;
        $movement = $publication === null ? null : $comparison->compare($publication, $prior);
        $authorization->manager($organization, $actor);
        $page = Inertia::render('strategy/b4w-company-scorecard', [
            'organization' => ['slug' => $organization->slug],
            'plan' => ['id' => $planRow->id, 'name' => $planRow->name],
            'year' => $year, 'years' => $years, 'history' => $history,
            'mode' => $publication !== null ? 'published' : 'preview',
            'publication' => $publication === null ? null : ['id' => $publication->id, 'revision' => $publication->revision],
            'assessment' => $assessment === null ? null : $view->project($assessment),
            'movement' => $movement,
            'priorYears' => $priorYears,
            'annualComparison' => $annualComparison,
            'canEditRules' => $publication === null && $planRow->starts->toDateString() <= $year.'-01-01' && $planRow->ends->toDateString() >= $year.'-12-31',
            'currentRule' => $publication === null && $current !== null ? ['id' => $current->id, 'revision' => $current->revision] : null,
            'canReview' => $publication === null && $assessment !== null && now()->toDateString() > $year.'-12-31'
                && $assessment['anchor_coverage']['complete'] && $assessment['coverage']['known_indicators'] === $assessment['coverage']['configured_indicators']
                && ($assessment['five_point']['attainment_level'] ?? null) !== null,
        ])->toResponse($request);
        $page->headers->set('Cache-Control', 'private, no-store');
        $page->headers->set('Referrer-Policy', 'no-referrer');

        return $page;
    }

    /** @return array<string,mixed> */
    private function summary(B4wCompanyPublication $publication): array
    {
        $snapshot = $publication->snapshot;
        $hasFive = is_array($snapshot['five_point'] ?? null);
        $score5 = $snapshot['five_point']['score'] ?? null;
        $score100 = $snapshot['score']['score'] ?? null;
        $pillars = [];
        foreach (['people', 'process', 'purpose'] as $pillar) {
            $pillars[$pillar] = $snapshot['score']['pillars'][$pillar]['score'] ?? null;
        }

        // Deliberately omit rule/anchor/source IDs, observations and audit reasons.
        return [
            'id' => $publication->id,
            'year' => $publication->year,
            'revision' => $publication->revision,
            'score' => $hasFive ? $score5 : $score100,
            'scale' => $hasFive ? 5 : 100,
            'pillars' => $pillars,
            'known' => $snapshot['coverage']['known_indicators'] ?? null,
            'configured' => $snapshot['coverage']['configured_indicators'] ?? null,
        ];
    }
}
