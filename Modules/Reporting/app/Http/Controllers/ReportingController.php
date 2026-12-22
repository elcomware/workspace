<?php

namespace Modules\Reporting\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Reporting\Actions\RunReport;
use Modules\Reporting\Models\Report;
use Modules\Reporting\Models\ReportRun;
use Modules\Reporting\Services\PortfolioOverview;
use Modules\Reporting\Services\ReportSourceRegistry;

final class ReportingController extends Controller
{
    public function index(
        Request $request,
        Organization $organization,
        AccessControl $access,
        ReportSourceRegistry $registry,
        PortfolioOverview $overview,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $canManage = $access->hasPermission($user, $organization, 'reporting.manage');
        $canReadFinance = $access->hasPermission($user, $organization, 'finance.manage');
        $can = static fn (string ...$codes): bool => array_reduce($codes, static fn (bool $carry, string $code): bool => $carry || $access->hasPermission($user, $organization, $code), false);

        $sources = ReportSourceRegistry::SOURCES;
        if (! $canReadFinance) {
            unset($sources['finance_ledger']);
        }

        $reports = Report::query()
            ->where('organization_id', $organization->id)
            ->when(! $canReadFinance, fn ($query) => $query->where('source', '<>', 'finance_ledger'))
            ->orderBy('name')
            ->get()
            ->map(static fn (Report $r): array => [
                'id' => $r->id,
                'name' => $r->name,
                'source' => $r->source,
                'chart_type' => $r->chart_type,
                'scope' => $r->scope,
            ])->all();

        $runs = ReportRun::query()
            ->where('organization_id', $organization->id)
            ->when(! $canReadFinance, fn ($query) => $query->whereHas('report', fn ($report) => $report->where('source', '<>', 'finance_ledger')))
            ->with('report:id,name,source')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(static fn (ReportRun $run): array => [
                'id' => $run->id,
                'report_name' => $run->report->name ?? '—',
                'source' => $run->report->source ?? '—',
                'status' => $run->status,
                'generated_at' => $run->generated_at->toDateTimeString(),
            ])->all();

        $previews = [];
        foreach (array_keys($sources) as $source) {
            $previews[$source] = $registry->aggregate($organization, $source);
        }

        return Inertia::render('reporting/index', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
            'canManage' => $canManage,
            'sources' => $sources,
            'chartTypes' => ReportSourceRegistry::CHART_TYPES,
            'reports' => $reports,
            'runs' => $runs,
            'previews' => $previews,
            'overview' => $overview->forOrganization($organization->id, $canReadFinance),
            'links' => [
                'board' => $can('delivery.manage', 'delivery.view'),
                'finance' => $canReadFinance,
                'documents' => $can('documents.manage', 'documents.view'),
            ],
            'today' => now()->toDateString(),
            'stats' => [
                'reports' => count($reports),
                'runs' => count($runs),
                'sources' => count($sources),
            ],
        ]);
    }

    public function storeReport(
        Request $request,
        Organization $organization,
        AccessControl $access,
        ReportSourceRegistry $registry,
    ): RedirectResponse {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'reporting.manage'), 403);

        $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'source' => ['required', 'string', 'max:80'],
            'chart_type' => ['required', 'string', 'in:bar,ring,line,table'],
            'scope' => ['required', 'string', 'in:organization,unit,private'],
        ]);

        abort_if($request->input('source') === 'finance_ledger' && ! $access->hasPermission($user, $organization, 'finance.manage'), 403);

        try {
            $registry->assertValidSource($request->string('source')->toString());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['source' => $e->getMessage()]);
        }

        Report::create([
            'organization_id' => $organization->id,
            'name' => $request->string('name')->toString(),
            'owner_id' => $membership->id,
            'source' => $request->string('source')->toString(),
            'chart_type' => $request->string('chart_type')->toString(),
            'filters' => [],
            'scope' => $request->string('scope')->toString(),
        ]);

        return back()->with('status', 'Report saved.');
    }

    public function execute(
        Request $request,
        Organization $organization,
        Report $report,
        AccessControl $access,
        RunReport $action,
    ): RedirectResponse {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'reporting.manage'), 403);
        abort_unless($report->organization_id === $organization->id, 404);
        abort_if($report->source === 'finance_ledger' && ! $access->hasPermission($user, $organization, 'finance.manage'), 404);

        $action->handle($organization, $membership, $report);

        return back()->with('status', 'Report executed.');
    }

    private function membership(Request $request): Membership
    {
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }
}
