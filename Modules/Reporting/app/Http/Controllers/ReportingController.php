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
use Modules\Reporting\Services\PortfolioOverview;
use Modules\Reporting\Services\ReportSourceRegistry;

final class ReportingController extends Controller
{
    public function index(
        Request $request,
        Organization $organization,
        AccessControl $access,
        PortfolioOverview $overview,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $membership = $access->activeMembership($user, $organization);
        abort_unless($membership instanceof Membership, 404);
        $permissions = $access->effectivePermissionCodes($membership);
        $can = static fn (string ...$codes): bool => in_array('access.manage', $permissions, true) || array_intersect($codes, $permissions) !== [];
        $canReadFinance = $can('finance.manage');

        return Inertia::render('reporting/index', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
            'overview' => $overview->forOrganization($organization->id, $canReadFinance),
            'links' => [
                'board' => $can('delivery.manage', 'delivery.view'),
                'finance' => $canReadFinance,
                'documents' => $access->allowsPermissionCodes($permissions, 'documents.entries.view'),
            ],
            'today' => now()->toDateString(),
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
            'scope' => ['required', 'string', 'in:organization,private'],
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
        string $report,
        AccessControl $access,
        RunReport $action,
    ): RedirectResponse {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'reporting.manage'), 403);
        $reportId = filter_var($report, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($reportId === false, 404);
        $record = Report::query()->where('organization_id', $organization->id)->whereKey($reportId)->firstOrFail();
        abort_unless($record->scope === 'organization' || ($record->scope === 'private' && $record->owner_id === $membership->id), 404);
        abort_if($record->source === 'finance_ledger' && ! $access->hasPermission($user, $organization, 'finance.manage'), 404);

        $action->handle($organization, $membership, $record);

        return back()->with('status', 'Report executed.');
    }

    private function membership(Request $request): Membership
    {
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }
}
