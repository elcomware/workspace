<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Services\ContributionScope;
use Modules\Strategy\Services\IndicatorSourceChoices;
use Modules\Strategy\Services\IndicatorSourcePolicies;

final class IndicatorSourceController
{
    public function __construct(private readonly ContributionScope $scopes) {}

    public function choices(Request $request, Organization $organization, string $kpi, IndicatorSourceChoices $choices): JsonResponse
    {
        $this->manager($request, $organization);
        $kpi = $this->positiveId($kpi);
        $indicator = Indicator::query()->where('organization_id', $organization->id)->whereKey($kpi)->whereHas('objective', fn ($q) => $q->where('organization_id', $organization->id)->whereNull('archived_at'))->firstOrFail();
        $data = $request->validate(['source' => ['required', 'in:key_result,contribution'], 'reducer' => ['required', 'in:latest,single,sum,ratio'], 'period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'], 'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $year = (string) $indicator->objective()->with('annualPlan')->firstOrFail()->annualPlan->year;
        if (substr($data['period_start'], 0, 4) !== $year || substr($data['period_end'], 0, 4) !== $year) {
            throw ValidationException::withMessages(['source' => __('Use dates within this annual objective.')]);
        }

        return response()->json($choices->read($indicator, $data['source'], $data['reducer'], $data['period_start'], $data['period_end'], $data['search'] ?? '', (int) ($data['page'] ?? 1)))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Organization $organization, string $kpi, IndicatorSourcePolicies $policies): RedirectResponse
    {
        $manager = $this->manager($request, $organization);
        $kpi = $this->positiveId($kpi);
        $policies->configure($organization, $manager, $kpi, $request->except('_token'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reporting source saved')]);

        return back();
    }

    private function positiveId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }

    private function manager(Request $request, Organization $organization): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        [$manager, $admin] = $this->scopes->actor($organization, $actor);
        abort_unless($admin, 403);

        return $manager;
    }
}
