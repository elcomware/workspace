<?php

namespace App\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\MembershipRoles;
use App\Contracts\Access\PendingApprovals;
use App\Contracts\Communications\InboxSummary;
use App\Contracts\Delivery\PersonalWorkDesk;
use App\Contracts\Delivery\Portfolio;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Finance\Receivables;
use App\Contracts\Marketing\CampaignCalendar;
use App\Contracts\People\PeopleQueues;
use App\Contracts\Sales\PipelineSummary;
use App\Contracts\Strategy\Scorecard;
use App\Contracts\Support\ServiceDesk;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityFeed;
use App\Contracts\Workspace\Tally;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The workspace dashboard: the director overview, the role desk for other
 * members, "My work" (?view=mine) and the private notebook (?view=notebook).
 *
 * Core screen: every module figure comes through an App\Contracts read model.
 */
class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        AccessControl $access,
        MembershipRoles $roles,
        MemberDirectory $directory,
        PortfolioSnapshot $delivery,
        PipelineSummary $sales,
        Scorecard $strategy,
        PriorityFeed $feed,
        PeopleQueues $people,
        Receivables $finance,
        ServiceDesk $support,
        CampaignCalendar $marketing,
        PendingApprovals $approvals,
        InboxSummary $inbox,
        PersonalWorkDesk $personal,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $today = now($user->timezone)->toDateString();

        $view = match ($request->query('view')) {
            'mine' => 'mine',
            'notebook' => 'notebook',
            default => 'overview',
        };

        $organization = $view === 'notebook' ? null : Organization::query()
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active'))
            ->when($view === 'mine' && $request->filled('organization'), fn ($query) => $query->where('slug', $request->string('organization')->toString()))
            ->orderBy('name')
            ->first(['id', 'name', 'slug', 'currency']);

        $workspace = null;
        if ($organization !== null) {
            $membership = $access->activeMembership($user, $organization);
            $permissions = $membership !== null ? array_values($access->effectivePermissionCodes($membership)) : [];
            $capabilities = $access->resourceCapabilities($permissions);
            $effective = array_values(array_unique([...$permissions, ...$capabilities]));
            $memberId = $membership?->id;
            // Reuse only the presentation summary already read by the shared
            // middleware, for the exact same user and selected organisation.
            // Membership and effective permissions above are still checked.
            $display = $request->attributes->get('workspace.display_summary');
            $sameDisplay = is_array($display)
                && ($display['user_id'] ?? null) === $user->id
                && ($display['organization_id'] ?? null) === $organization->id
                && array_key_exists('role', $display)
                && ($display['role'] === null || is_string($display['role']))
                && is_int($display['unread'] ?? null);
            $role = $sameDisplay ? $display['role'] : $roles->primaryRoleTitle($user->id, $organization->id);

            $workspace = [
                'organization' => ['name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
                'me' => [
                    'memberId' => $memberId,
                    'name' => $user->name,
                    'role' => $role ?? 'Employee',
                    'permissions' => $effective,
                    'director' => in_array('access.manage', $permissions, true),
                ],
                'members' => collect($directory->displayNames($organization->id))
                    ->map(fn (string $name, int $id) => ['id' => $id, 'name' => $name])->values()->all(),
                'portfolio' => $view === 'overview' ? $delivery->portfolio($organization->id) : new Portfolio,
            ];

            if ($view === 'mine' && $membership !== null) {
                $filter = $request->string('work_filter', 'open')->toString();
                $focus = $request->integer('task') ?: null;
                $agendaMonth = null;
                if ($focus === null && $request->query('work_tab') !== 'assigned' && $request->query('work_mode') !== 'board') {
                    $candidate = $request->query('agenda_month');
                    $agendaMonth = is_string($candidate) && preg_match('/\A(?:19[0-9]{2}|20[0-9]{2}|2100)-(?:0[1-9]|1[0-2])\z/', $candidate) === 1 ? $candidate : substr($today, 0, 7);
                }
                $workspace = array_replace($workspace, $personal->read($organization, $membership, $today, $filter, min(10000, max(1, $request->integer('work_page', 1))), min(10000, max(1, $request->integer('assigned_page', 1))), $focus, $agendaMonth));
                $workspace['google_calendar_available'] = Route::has(['integrations.connections.google-calendar.status', 'integrations.connections.google-calendar.connect', 'integrations.connections.google-calendar.disconnect', 'integrations.connections.google-calendar.provision', 'integrations.connections.google-calendar.occurrences.status', 'integrations.connections.google-calendar.occurrences.share']);
            }

            if ($view === 'overview') {
                $context = new PriorityContext($organization->id, $organization->slug, $user->id, $memberId, $effective, $today);
                $queues = $people->queues($organization->id);
                $unread = $membership !== null && in_array('communications.conversations.view', $capabilities, true) ? ($sameDisplay ? $display['unread'] : $inbox->unreadCount($membership, $permissions)) : 0;
                $workspace += [
                    'pipeline' => $sales->summaryScoped($organization->id, in_array('sales.pipeline.view', $capabilities, true), in_array('sales.proposals.view', $capabilities, true)),
                    'scorecard' => $strategy->year($organization->id, (int) substr($today, 0, 4)),
                    'priorities' => $feed->for($context, $delivery),
                    'desk' => [
                        'applications' => $queues->applicationsInReview,
                        'onboarding' => $queues->activeOnboarding,
                        'leave' => $queues->leaveRequests,
                        'invoices' => $finance->openInvoices($organization->id),
                        'support' => $support->openRequests($organization->id),
                        'campaigns' => $marketing->activeCampaigns($organization->id),
                        'approvals' => $approvals->awaiting($organization->id, $memberId),
                        'unread' => new Tally($unread, $unread),
                    ],
                ];
            }
        }

        if ($workspace !== null) {
            // Keep the same routed My Work data, but not the overview and notebook modules.
            return Inertia::render($view === 'mine' ? 'dashboard/personal-desk' : 'dashboard', [
                'view' => $view,
                'today' => $today,
                'overview' => $workspace,
                'week' => [],
                'notes' => [],
            ]);
        }

        $start = now($user->timezone)->startOfDay()->subDays(6);
        $notes = DB::table('personal_notes')->where('user_id', $user->id);
        $counts = (clone $notes)->where('created_at', '>=', $start->copy()->utc())->pluck('created_at')
            ->countBy(fn ($t) => Carbon::parse($t)->setTimezone($user->timezone)->toDateString());

        return Inertia::render('dashboard', [
            'view' => $view,
            'today' => $today,
            'overview' => $workspace,
            'week' => array_map(function (int $i) use ($start, $counts): array {
                $day = $start->copy()->addDays($i)->toDateString();

                return ['day' => $day, 'count' => $counts->get($day, 0)];
            }, range(0, 6)),
            'notes' => $notes->latest('id')->limit(6)->get()->map(fn ($r) => [
                'id' => $r->id,
                'content' => json_decode($r->content, true),
                'created' => Carbon::parse($r->created_at)->toISOString(),
            ]),
        ]);
    }
}
