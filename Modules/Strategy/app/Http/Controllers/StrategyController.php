<?php

namespace Modules\Strategy\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Catalogue\OfferPortfolio;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Strategy\Actions\CreateObjective;
use Modules\Strategy\Actions\SaveGoal;
use Modules\Strategy\Actions\SaveStake;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\OfferResult;
use Modules\Strategy\Models\OfferStrategy;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderReading;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\DirectionDashboardData;
use Modules\Strategy\Services\PlanningState;

final class StrategyController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    public function index(Request $request, Organization $organization, DirectionDashboardData $data): Response
    {
        $planId = $request->filled('plan') ? $request->integer('plan') : null;
        $requestedSection = $request->string('section')->toString();
        $section = $requestedSection !== ''
            ? $requestedSection
            : ($request->string('view')->toString() === 'units' ? 'units' : 'overview');

        return Inertia::render('strategy/index', $data->forOrganization($organization, $this->actor($request), $planId, $section));
    }

    public function storePlan(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorize($request, $organization);
        $data = $this->validatePlan($request, true);
        $actor = $this->actor($request);

        $plan = StrategicPlan::create([
            'organization_id' => $organization->id,
            'name' => $data['name'],
            'approach' => $data['approach'],
            'starts' => $data['start'].'-01-01',
            'ends' => $data['end'].'-12-31',
            'purpose' => $data['intent'],
            'mission' => $data['mission'],
            'vision' => $data['vision'],
            'values' => $data['values'],
            'status' => 'active',
            'owner_id' => $actor->id,
        ]);
        $this->audit->record($organization, $actor, 'strategy.plan.created', 'strategic_plan', $plan->id, ['name' => $plan->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Strategic plan saved']);

        return back();
    }

    public function updatePlan(Request $request, Organization $organization, int $plan): RedirectResponse
    {
        $this->authorize($request, $organization);
        $data = $this->validatePlan($request, false);
        $model = $this->plan($organization, $plan);
        $model->update([
            'name' => $data['name'],
            'approach' => $data['approach'],
            'purpose' => $data['intent'],
            'mission' => $data['mission'],
            'vision' => $data['vision'],
            'values' => $data['values'],
        ]);
        $this->audit->record($organization, $this->actor($request), 'strategy.plan.updated', 'strategic_plan', $model->id, ['name' => $model->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Strategic plan saved']);

        return back();
    }

    public function storeGoal(Request $request, Organization $organization, int $plan, SaveGoal $action): RedirectResponse
    {
        return $this->saveGoal($request, $organization, $plan, null, $action);
    }

    public function updateGoal(Request $request, Organization $organization, int $plan, string $goal, SaveGoal $action): RedirectResponse
    {
        return $this->saveGoal($request, $organization, $plan, $goal, $action);
    }

    /** Legacy single-year objective endpoint, kept for existing clients. */
    public function storeObjective(Request $request, Organization $organization, CreateObjective $action): RedirectResponse
    {
        $this->authorize($request, $organization);
        $request->validate([
            'annual_plan_id' => ['required', 'integer', 'min:1'],
            'pillar' => ['required', 'string', 'in:people,process,purpose'],
            'title' => ['required', 'string', 'max:200'],
            'weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'due_on' => ['required', 'date'],
        ]);

        $action->handle($organization, $this->actor($request), [
            'annual_plan_id' => $request->integer('annual_plan_id'),
            'parent_id' => null,
            'pillar' => $request->string('pillar')->toString(),
            'title' => $request->string('title')->toString(),
            'weight' => $request->string('weight')->toString(),
            'due_on' => $request->string('due_on')->toString(),
        ]);

        return back();
    }

    /** Records one measurement against the objective of the year it was observed in. */
    public function storeMeasurement(Request $request, Organization $organization, SaveGoal $goals): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'goal' => ['required', 'string', 'max:64'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'value' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'note' => ['required', 'string', 'max:1000'],
        ], ['date.before_or_equal' => 'Use a date no later than today.', 'note.required' => 'Add the source of this measurement.']);

        $plan = $this->plan($organization, (int) $data['plan_id']);
        $year = (int) substr((string) $data['date'], 0, 4);
        $objective = $goals->thread($organization->id, $plan->id, (string) $data['goal'])
            ->first(fn (Objective $o): bool => (int) $o->getAttribute('plan_year') === $year);
        abort_unless($objective instanceof Objective, 404);
        $actor = $this->actor($request);
        abort_unless($objective->owner_id === $actor->id || $this->can($request, $organization), 403);

        $indicator = Indicator::query()->where('organization_id', $organization->id)->where('objective_id', $objective->id)->orderBy('id')->first();
        if (! $indicator instanceof Indicator) {
            throw ValidationException::withMessages(['goal' => 'Define the measure for this objective first.']);
        }

        Measurement::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'indicator_id' => $indicator->id, 'period_end' => (string) $data['date']],
            [
                'actual' => number_format((float) $data['value'], 6, '.', ''),
                'note' => trim((string) $data['note']),
                'recorded_by' => $actor->id,
                'recorded_at' => now(),
                'evidence_id' => null,
            ],
        );
        $this->audit->record($organization, $actor, 'strategy.measurement.recorded', 'indicator', $indicator->id, ['date' => $data['date'], 'value' => $data['value']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Measurement recorded']);

        return back();
    }

    public function storeStakeholder(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorize($request, $organization);
        $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('stakeholders', 'name')->where('organization_id', $organization->id)],
            'kind' => ['nullable', 'string', 'max:48'],
        ], ['name.unique' => 'Enter a unique stakeholder group name.']);

        $group = Stakeholder::create([
            'organization_id' => $organization->id,
            'name' => trim($request->string('name')->toString()),
            'kind' => $request->string('kind')->toString() ?: 'group',
            'power' => max(1, min(5, $request->integer('power', 3))),
            'interest_level' => max(1, min(5, $request->integer('interest_level', 3))),
            'engagement_strategy' => trim($request->string('engagement_strategy')->toString()) ?: null,
            'notes' => trim($request->string('notes')->toString()) ?: null,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stakeholder group saved']);
        Inertia::flash('stakeholderGroup', $group->id);

        return back();
    }

    public function updateStakeholder(Request $request, Organization $organization, int $stakeholder): RedirectResponse
    {
        $this->authorize($request, $organization);
        $group = Stakeholder::query()->where('organization_id', $organization->id)->findOrFail($stakeholder);
        $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('stakeholders', 'name')->where('organization_id', $organization->id)->ignore($group->id)],
        ], ['name.unique' => 'Enter a unique stakeholder group name.']);
        $group->update([
            'name' => trim($request->string('name')->toString()),
            'power' => $request->filled('power') ? max(1, min(5, $request->integer('power'))) : $group->power,
            'interest_level' => $request->filled('interest_level') ? max(1, min(5, $request->integer('interest_level'))) : $group->interest_level,
            'engagement_strategy' => $request->has('engagement_strategy') ? (trim($request->string('engagement_strategy')->toString()) ?: null) : $group->engagement_strategy,
            'notes' => $request->has('notes') ? (trim($request->string('notes')->toString()) ?: null) : $group->notes,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stakeholder group saved']);

        return back();
    }

    public function storeStake(Request $request, Organization $organization, int $plan, SaveStake $action): RedirectResponse
    {
        return $this->saveStake($request, $organization, $plan, null, $action);
    }

    public function updateStake(Request $request, Organization $organization, int $plan, string $stake, SaveStake $action): RedirectResponse
    {
        return $this->saveStake($request, $organization, $plan, $stake, $action);
    }

    public function storeReading(Request $request, Organization $organization, string $stake, SaveStake $stakes, SaveGoal $goals): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'value' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'note' => ['required', 'string', 'max:1500'],
        ], ['date.before_or_equal' => 'Use a date up to today and give the source of the observation.']);

        $interest = $stakes->forYear($organization->id, $stake, (int) substr((string) $data['date'], 0, 4));
        abort_unless($interest !== null, 404);
        if ($interest->source !== 'Direct') {
            throw ValidationException::withMessages(['value' => 'This commitment reads its results from the objective.']);
        }
        $actor = $this->actor($request);
        $owner = Objective::query()->join('indicators', 'indicators.objective_id', '=', 'objectives.id')
            ->where('indicators.id', $interest->indicator_id)->value('objectives.owner_id');
        abort_unless((int) $owner === $actor->id || $this->can($request, $organization), 403);

        StakeholderReading::create([
            'organization_id' => $organization->id,
            'interest_id' => $interest->id,
            'observed_on' => (string) $data['date'],
            'value' => number_format((float) $data['value'], 6, '.', ''),
            'note' => trim((string) $data['note']),
            'recorded_by' => $actor->id,
        ]);
        $this->audit->record($organization, $actor, 'strategy.stake.reading_recorded', 'stakeholder_interest', $interest->id, ['date' => $data['date']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stakeholder result saved']);

        return back();
    }

    /** Saves the competitive position of one offer, or of every offer in its service group. */
    public function storePosition(Request $request, Organization $organization, int $plan): RedirectResponse
    {
        $this->authorize($request, $organization);
        $model = $this->plan($organization, $plan);
        $data = $request->validate([
            'offers' => ['required', 'array', 'min:1'],
            'offers.*' => ['integer', Rule::in($this->offerIds($organization))],
            'approach' => ['required', 'string', Rule::in(PlanningState::APPROACHES)],
            'reason' => ['required', 'string', 'max:800'],
        ], ['reason.required' => 'Explain the intended impact.']);

        /** @var list<int> $offers */
        $offers = $data['offers'];
        foreach ($offers as $offer) {
            OfferStrategy::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'plan_id' => $model->id, 'offer_id' => (int) $offer],
                ['positioning' => $data['approach'], 'rationale' => trim((string) $data['reason'])],
            );
        }
        $this->audit->record($organization, $this->actor($request), 'strategy.offer.positioned', 'strategic_plan', $model->id, ['offers' => $offers]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Offer strategy saved']);

        return back();
    }

    public function storeCheck(Request $request, Organization $organization, int $plan): RedirectResponse
    {
        $this->authorize($request, $organization);
        $model = $this->plan($organization, $plan);
        $data = $request->validate([
            'offer' => ['required', 'integer', Rule::in($this->offerIds($organization))],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'quality' => ['required', 'numeric', 'min:0', 'max:100'],
            'revenue' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'cost' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'note' => ['required', 'string', 'max:800'],
        ], ['date.before_or_equal' => 'Enter the evidence and a valid date up to today.']);

        $strategy = OfferStrategy::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'plan_id' => $model->id, 'offer_id' => (int) $data['offer']],
            ['positioning' => $model->approach, 'rationale' => $model->purpose],
        );
        $actor = $this->actor($request);
        OfferResult::create([
            'organization_id' => $organization->id,
            'strategy_id' => $strategy->id,
            'period_end' => (string) $data['date'],
            'sales' => number_format((float) $data['revenue'], 4, '.', ''),
            'cost' => number_format((float) $data['cost'], 4, '.', ''),
            'currency' => $organization->currency,
            'quality' => number_format((float) $data['quality'], 4, '.', ''),
            'satisfaction' => number_format((float) $data['quality'], 4, '.', ''),
            'note' => trim((string) $data['note']),
            'recorded_by' => $actor->id,
        ]);
        $this->audit->record($organization, $actor, 'strategy.offer.checked', 'offer_strategy', $strategy->id, ['date' => $data['date']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Delivery check recorded']);

        return back();
    }

    private function saveGoal(Request $request, Organization $organization, int $plan, ?string $goal, SaveGoal $action): RedirectResponse
    {
        $this->authorize($request, $organization);
        $model = $this->plan($organization, $plan);
        $unitIds = array_map(static fn ($u): int => $u->id, app(OrganizationUnits::class)->forOrganization($organization->id));
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'audience' => ['nullable', 'string', 'max:120'],
            'area' => ['required', Rule::in(PlanningState::AREAS)],
            'unit_id' => ['required', 'integer', Rule::in($unitIds)],
            'owner_id' => ['required', 'integer'],
            'measure' => ['required', 'string', 'max:160'],
            'symbol' => ['required', 'string', 'max:30'],
            'method' => ['required', Rule::in(PlanningState::METHODS)],
            'baseline' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'direction' => ['required', Rule::in(['higher', 'lower'])],
            'annual' => ['required', 'array'],
            'annual.*.target' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'annual.*.task' => ['required', 'string', 'max:300'],
        ], ['annual.*.task.required' => 'Add an action for every year.']);

        /** @var array<int|string, array{target: float|int|string, task: string}> $annual */
        $annual = $data['annual'];
        $action->handle($organization, $this->actor($request), $model, $goal, [
            'title' => trim((string) $data['title']),
            'audience' => isset($data['audience']) ? trim((string) $data['audience']) : null,
            'area' => (string) $data['area'],
            'unit_id' => (int) $data['unit_id'],
            'owner_id' => (int) $data['owner_id'],
            'measure' => trim((string) $data['measure']),
            'symbol' => trim((string) $data['symbol']),
            'method' => (string) $data['method'],
            'baseline' => (float) $data['baseline'],
            'lower' => $data['direction'] === 'lower',
            'annual' => $annual,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Annual targets saved']);

        return back();
    }

    private function saveStake(Request $request, Organization $organization, int $plan, ?string $stake, SaveStake $action): RedirectResponse
    {
        $this->authorize($request, $organization);
        $model = $this->plan($organization, $plan);
        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'goal' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:240'],
            'source' => ['required', Rule::in(['Direct', 'Objective'])],
            'measure' => ['nullable', 'string', 'max:140'],
            'symbol' => ['nullable', 'string', 'max:24'],
            'method' => ['nullable', Rule::in(PlanningState::METHODS)],
            'direction' => ['nullable', Rule::in(['higher', 'lower'])],
            'targets' => ['nullable', 'array'],
            'targets.*' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
        ], ['title.required' => 'Describe the interest and the way it will be measured.']);

        /** @var array<int|string, float|int|string|null> $targets */
        $targets = $data['targets'] ?? [];
        $action->handle($organization, $this->actor($request), $model, $stake, [
            'group_id' => (int) $data['group_id'],
            'goal' => (string) $data['goal'],
            'title' => trim((string) $data['title']),
            'source' => (string) $data['source'],
            'measure' => isset($data['measure']) ? trim((string) $data['measure']) : null,
            'symbol' => isset($data['symbol']) ? trim((string) $data['symbol']) : null,
            'method' => isset($data['method']) ? (string) $data['method'] : null,
            'lower' => ($data['direction'] ?? 'higher') === 'lower',
            'targets' => $targets,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stake saved']);

        return back();
    }

    /** @return array{name: string, approach: string, intent: string, mission: string|null, vision: string|null, values: list<string>|null, start: int, end: int} */
    private function validatePlan(Request $request, bool $creating): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'approach' => ['required', Rule::in(PlanningState::APPROACHES)],
            'intent' => ['required', 'string', 'max:2000'],
            'mission' => ['nullable', 'string', 'max:1000'],
            'vision' => ['nullable', 'string', 'max:1000'],
            'values' => ['nullable', 'array'],
            'values.*' => ['string', 'max:80'],
        ];
        if ($creating) {
            $rules['start'] = ['required', 'integer', 'min:1900', 'max:2199'];
            $rules['end'] = ['required', 'integer', 'gte:start', 'max:2208'];
        }
        $data = $request->validate($rules, ['end.gte' => 'Enter a name, intent and a period of one to ten years.']);
        $start = (int) ($data['start'] ?? 0);
        $end = (int) ($data['end'] ?? 0);
        if ($creating && $end > $start + 9) {
            throw ValidationException::withMessages(['end' => 'Enter a name, intent and a period of one to ten years.']);
        }

        /** @var list<string>|null $values */
        $values = isset($data['values']) && is_array($data['values'])
            ? array_values(array_filter(array_map('trim', $data['values']), static fn (string $v): bool => $v !== ''))
            : null;

        return [
            'name' => trim((string) $data['name']),
            'approach' => (string) $data['approach'],
            'intent' => trim((string) $data['intent']),
            'mission' => isset($data['mission']) ? (trim((string) $data['mission']) ?: null) : null,
            'vision' => isset($data['vision']) ? (trim((string) $data['vision']) ?: null) : null,
            'values' => $values,
            'start' => $start,
            'end' => $end,
        ];
    }

    /** @return list<int> */
    private function offerIds(Organization $organization): array
    {
        return array_map(static fn ($offer): int => $offer->id, app(OfferPortfolio::class)->activeOffers($organization->id));
    }

    private function plan(Organization $organization, int $plan): StrategicPlan
    {
        return StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($plan);
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }

    private function can(Request $request, Organization $organization): bool
    {
        $user = $request->user();

        return $user !== null && $this->access->hasPermission($user, $organization, 'strategy.manage');
    }

    private function authorize(Request $request, Organization $organization): void
    {
        abort_unless($this->can($request, $organization), 403);
    }
}
