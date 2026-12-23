<?php

namespace Modules\Strategy\Http\Controllers;

use App\Contracts\Access\OrganizationUnits;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wAnnualPlans;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\B4wMeasurementPin;
use Symfony\Component\HttpFoundation\Response;

final class B4wCompanyRulesController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    private const PILLARS = ['people', 'process', 'purpose'];

    public function show(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization, OrganizationUnits $units): Response
    {
        $member = $this->manager($request, $organization, $authorization);
        $year = $this->year($request->query('year'));
        $planRow = $this->plan($organization, $plan, $year);
        $anchors = AnnualPlan::query()->where('organization_id', $organization->id)->where('plan_id', $planRow->id)->where('year', $year)->orderBy('id')->limit(301)->get(['id', 'unit_id']);
        abort_if($anchors->count() > 300, 422);
        $names = $units->namesForIds($organization->id, array_values($anchors->map(fn (AnnualPlan $row): int => $row->unit_id)->unique()->all()));
        $current = B4wCompanyVersion::query()->where('organization_id', $organization->id)->where('plan_id', $planRow->id)->where('year', $year)->orderByDesc('revision')->first();
        $rules = array_fill_keys(self::PILLARS, []);
        if ($current !== null) {
            foreach (self::PILLARS as $pillar) {
                foreach ($current->configuration[$pillar] as $element) {
                    $leaves = [];
                    foreach ($element['leaves'] as $leaf) {
                        $leaves[] = ['indicator' => (string) $leaf['indicator'], 'weight' => $leaf['weight'], 'domain' => $leaf['domain'], 'function' => $leaf['function'], 'pin' => $this->pinDto($leaf, null)];
                    }
                    $rules[$pillar][] = ['key' => $element['key'], 'label' => $element['label'], 'weight' => $element['weight'], 'leaves' => $leaves];
                }
            }
        }
        $authorization->manager($organization, $member);
        $response = Inertia::render('strategy/b4w-company-rules', [
            'organization' => ['slug' => $organization->slug], 'plan' => ['id' => (string) $planRow->id, 'name' => $planRow->name], 'year' => $year,
            'current' => $current === null ? null : ['id' => (string) $current->id, 'revision' => $current->revision, 'hasPolicy' => $current->presentation_policy !== null],
            'anchors' => $anchors->map(fn (AnnualPlan $row): array => ['id' => (string) $row->id, 'label' => $names[$row->unit_id] ?? __('Annual plan').' #'.$row->id])->values()->all(), 'rules' => $rules,
        ])->toResponse($request);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function indicators(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization): JsonResponse
    {
        $member = $this->manager($request, $organization, $authorization);
        $year = $this->year($request->query('year'));
        $planRow = $this->plan($organization, $plan, $year);
        $anchorId = $this->id($request->query('anchor'));
        $pillar = $request->query('pillar');
        abort_unless(is_string($pillar) && in_array($pillar, self::PILLARS, true), 422);
        $after = $request->query('after');
        $cursor = $after === null ? 0 : $this->id($after);
        AnnualPlan::query()->where('organization_id', $organization->id)->where('plan_id', $planRow->id)->where('year', $year)->whereKey($anchorId)->firstOrFail();
        $rows = Indicator::query()->join('objectives as o', fn ($j) => $j->on('o.id', 'indicators.objective_id')->on('o.organization_id', 'indicators.organization_id'))
            ->where('indicators.organization_id', $organization->id)->where('o.annual_plan_id', $anchorId)->where('o.pillar', $pillar)->whereNull('o.archived_at')
            ->where('indicators.id', '>', $cursor)->orderBy('indicators.id')->limit(26)->get(['indicators.id', 'indicators.name', 'indicators.objective_id', 'indicators.baseline', 'indicators.target', 'indicators.direction', 'indicators.unit', 'indicators.method', 'o.title as objective_title']);
        $page = $rows->take(25)->map(function (Indicator $metric) use ($organization, $planRow, $year, $anchorId): array {
            $pin = ['indicator' => $metric->id, 'label' => $metric->name, 'objective' => $metric->objective_id, 'annual_plan_id' => $anchorId,
                'baseline' => $metric->baseline, 'target' => $metric->target, 'direction' => $metric->direction, 'unit' => $metric->unit, 'method' => $metric->method];

            return ['indicator' => (string) $metric->id, 'pin' => $this->pinDto($pin, B4wMeasurementPin::stamp($organization->id, $planRow->id, $year, $pin), (string) $metric->getAttribute('objective_title'))];
        })->values();
        $authorization->manager($organization, $member);

        return response()->json(['items' => $page, 'next' => $rows->count() > 25 ? $page->last()['indicator'] : null], 200, self::HEADERS);
    }

    public function store(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization, B4wCompanyPlans $plans): JsonResponse
    {
        $member = $this->manager($request, $organization, $authorization);
        if (! $request->isJson() || ! $request->expectsJson()) {
            return response()->json(['message' => __('Use the scorecard form.')], 406, self::HEADERS);
        }
        if (strlen($request->getContent()) > 262144) {
            return response()->json(['message' => __('The request is too large.')], 413, self::HEADERS);
        }
        try {
            $body = $request->json()->all();
            if (array_diff(array_keys($body), ['year', 'previous', 'configuration', 'pins']) !== [] || ! array_key_exists('previous', $body) || ! is_array($body['configuration'] ?? null) || ! is_array($body['pins'] ?? null) || ! array_is_list($body['pins']) || count($body['pins']) > 300) {
                $this->invalid();
            }
            $year = $this->year($body['year'] ?? null);
            $planRow = $this->plan($organization, $plan, $year);
            $previous = $body['previous'] === null ? null : $this->id($body['previous']);
            $configuration = $body['configuration'];
            if (count($configuration) !== 3 || array_diff(self::PILLARS, array_keys($configuration)) !== []) {
                $this->invalid();
            }
            $total = 0;
            foreach ($configuration as $elements) {
                if (! is_array($elements) || ! array_is_list($elements) || count($elements) > 100) {
                    $this->invalid();
                }
                foreach ($elements as $element) {
                    if (! is_array($element) || ! is_array($element['leaves'] ?? null) || ! array_is_list($element['leaves']) || count($element['leaves']) > 100) {
                        $this->invalid();
                    }
                    $total += count($element['leaves']);
                    if ($total > 300) {
                        $this->invalid();
                    }
                }
            }
            $pins = [];
            foreach ($body['pins'] as $entry) {
                if (! is_array($entry) || count($entry) !== 2 || ! is_string($entry['stamp'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $entry['stamp']) !== 1) {
                    $this->invalid();
                }
                $id = $this->id($entry['indicator'] ?? null);
                if (isset($pins[$id])) {
                    $this->invalid();
                }
                $pins[$id] = $entry['stamp'];
            }
            $id = $plans->record($organization, $member, $planRow->id, $year, $previous, $configuration, null, $pins);
        } catch (ValidationException $error) {
            return response()->json(['errors' => $error->errors()], 422, self::HEADERS);
        }

        return response()->json(['id' => (string) $id], 201, self::HEADERS);
    }

    /**
     * @param  array<string,mixed>  $pin
     * @return array<string,mixed>
     */
    private function pinDto(array $pin, ?string $stamp, ?string $objectiveTitle = null): array
    {
        return ['indicator' => (string) $pin['indicator'], 'objectiveTitle' => $objectiveTitle, 'label' => $pin['label'], 'objective' => (string) $pin['objective'], 'anchor' => (string) $pin['annual_plan_id'],
            'baseline' => $pin['baseline'], 'target' => $pin['target'], 'direction' => $pin['direction'], 'unit' => $pin['unit'], 'method' => $pin['method'], 'stamp' => $stamp];
    }

    private function manager(Request $request, Organization $organization, B4wAnnualPlans $authorization): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);

        return $authorization->manager($organization, $actor);
    }

    private function year(mixed $year): int
    {
        abort_unless((is_string($year) || is_int($year)) && preg_match('/^[0-9]{4}$/D', (string) $year) === 1 && (int) $year >= 1900, 422);

        return (int) $year;
    }

    private function id(mixed $id): int
    {
        abort_unless(is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/D', $id) === 1, 422);

        return (int) $id;
    }

    private function plan(Organization $org, string $id, int $year): StrategicPlan
    {
        $plan = StrategicPlan::query()->where('organization_id', $org->id)->whereKey($this->id($id))->firstOrFail();
        abort_unless($plan->starts->toDateString() <= $year.'-01-01' && $plan->ends->toDateString() >= $year.'-12-31', 422);

        return $plan;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['configuration' => __('Review the annual measurement rules.')]);
    }
}
