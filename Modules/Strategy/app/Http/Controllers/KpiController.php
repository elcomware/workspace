<?php

namespace Modules\Strategy\Http\Controllers;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Strategy\Actions\ImportKpiMeasurementsCsv;
use Modules\Strategy\Actions\SaveKpi;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Policies\StrategyPolicy;

final class KpiController
{
    public function __construct(
        private readonly StrategyPolicy $policy,
        private readonly AuditTrail $audit,
    ) {}

    public function store(Request $request, Organization $organization, SaveKpi $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $action->handle($organization, $this->actor($request), null, $this->validateKpi($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'KPI created']);

        return back();
    }

    public function update(Request $request, Organization $organization, int $kpi, SaveKpi $action): RedirectResponse
    {
        $model = Indicator::query()->where('organization_id', $organization->id)->findOrFail($kpi);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->recordMeasurement($user, $organization, $actor, $model), 403);
        $action->handle($organization, $actor, $model, $this->validateKpi($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'KPI updated']);

        return back();
    }

    public function storeReading(Request $request, Organization $organization, int $kpi): RedirectResponse
    {
        $model = Indicator::query()->where('organization_id', $organization->id)->findOrFail($kpi);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->recordMeasurement($user, $organization, $actor, $model), 403);

        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'value' => ['required', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'note' => ['required', 'string', 'max:1000'],
        ]);

        Measurement::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'indicator_id' => $model->id, 'period_end' => (string) $data['date']],
            [
                'actual' => number_format((float) $data['value'], 6, '.', ''),
                'note' => trim((string) $data['note']),
                'recorded_by' => $actor->id,
                'recorded_at' => now(),
            ],
        );

        $this->audit->record($organization, $actor, 'strategy.kpi.measured', 'indicator', $model->id, ['date' => $data['date'], 'value' => $data['value']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'KPI reading saved']);

        return back();
    }

    public function importCsv(Request $request, Organization $organization, ImportKpiMeasurementsCsv $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);

        $request->validate([
            'csv' => ['required_without:file', 'nullable', 'string', 'max:500000'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $content = $request->hasFile('file')
            ? (string) file_get_contents((string) $request->file('file')?->getRealPath())
            : (string) $request->string('csv')->toString();

        $result = $action->handle($organization, $this->actor($request), $content);
        $msg = "Imported {$result['imported']} reading".($result['imported'] === 1 ? '' : 's').($result['skipped'] > 0 ? " ({$result['skipped']} skipped)" : '');
        Inertia::flash('toast', ['type' => $result['skipped'] > 0 && $result['imported'] === 0 ? 'error' : 'success', 'message' => $msg]);
        Inertia::flash('csvImportResult', $result);

        return back();
    }

    /**
     * @return array{
     *     objective_id: int,
     *     parent_indicator_id: int|null,
     *     owner_id: int|null,
     *     name: string,
     *     definition: string|null,
     *     formula: string|null,
     *     unit: string,
     *     cadence: string,
     *     direction: string,
     *     method: string,
     *     baseline: float,
     *     target: float,
     *     threshold_green: float|null,
     *     threshold_amber: float|null,
     *     threshold_red: float|null,
     *     quarterly_targets: array<string, float|int|null>|null,
     * }
     */
    private function validateKpi(Request $request): array
    {
        $d = $request->validate([
            'objective_id' => ['required', 'integer', 'min:1'],
            'parent_indicator_id' => ['nullable', 'integer', 'min:1'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:180'],
            'definition' => ['nullable', 'string', 'max:1000'],
            'formula' => ['nullable', 'string', 'max:500'],
            'unit' => ['required', 'string', 'max:48'],
            'cadence' => ['required', Rule::in(['weekly', 'monthly', 'quarterly', 'annual'])],
            'direction' => ['required', Rule::in(['increase', 'decrease', 'maintain'])],
            'method' => ['required', Rule::in(['Latest', 'Average', 'Total'])],
            'baseline' => ['required', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'target' => ['required', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'threshold_green' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'threshold_amber' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'threshold_red' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'quarterly_targets' => ['nullable', 'array'],
        ]);

        /** @var array<string, float|int|null>|null $qt */
        $qt = isset($d['quarterly_targets']) && is_array($d['quarterly_targets']) ? $d['quarterly_targets'] : null;

        return [
            'objective_id' => (int) $d['objective_id'],
            'parent_indicator_id' => isset($d['parent_indicator_id']) ? (int) $d['parent_indicator_id'] : null,
            'owner_id' => isset($d['owner_id']) ? (int) $d['owner_id'] : null,
            'name' => (string) $d['name'],
            'definition' => isset($d['definition']) ? (string) $d['definition'] : null,
            'formula' => isset($d['formula']) ? (string) $d['formula'] : null,
            'unit' => (string) $d['unit'],
            'cadence' => (string) $d['cadence'],
            'direction' => (string) $d['direction'],
            'method' => (string) $d['method'],
            'baseline' => (float) $d['baseline'],
            'target' => (float) $d['target'],
            'threshold_green' => isset($d['threshold_green']) ? (float) $d['threshold_green'] : null,
            'threshold_amber' => isset($d['threshold_amber']) ? (float) $d['threshold_amber'] : null,
            'threshold_red' => isset($d['threshold_red']) ? (float) $d['threshold_red'] : null,
            'quarterly_targets' => $qt,
        ];
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
