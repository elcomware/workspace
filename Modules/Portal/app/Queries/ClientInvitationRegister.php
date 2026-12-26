<?php

namespace Modules\Portal\Queries;

use App\Contracts\Delivery\ClientProjects;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Services\PortalGrantEligibility;
use stdClass;

final readonly class ClientInvitationRegister
{
    public function __construct(private ClientProjects $projects, private PortalGrantEligibility $eligibility) {}

    /** @return array<string,mixed> */
    public function read(Organization $organization, string $search, string $state, int $page, ?int $selected): array
    {
        $now = now();
        $base = DB::table('portal_invitations as i')->join('users as u', 'u.id', 'i.user_id')
            ->where('i.organization_id', $organization->id);
        $status = "CASE WHEN i.accepted_at IS NOT NULL THEN 'accepted' WHEN i.revoked_at IS NOT NULL THEN 'revoked' WHEN i.expires_at <= ? OR (i.access_expires_at IS NOT NULL AND i.access_expires_at <= ?) THEN 'expired' ELSE 'pending' END";
        $query = $base->select(['i.id', 'i.email', 'u.name', 'i.project_id', 'i.contact_id', 'i.can_approve', 'i.expires_at', 'i.access_expires_at', 'i.created_at'])
            ->selectRaw($status.' AS state', [$now, $now]);
        $records = DB::query()->fromSub($query, 'invite');
        $counts = (clone $records)->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state');
        $filtered = (clone $records)->when($state !== 'all', fn ($q) => $q->where('state', $state))
            ->when($search !== '', fn ($q) => $q->where(fn ($f) => $f->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')));
        $result = $filtered->orderByDesc('id')->paginate(20, page: $page);
        $selection = $selected === null ? $result->getCollection()->first() : (clone $records)->where('id', $selected)->first();
        abort_if($selected !== null && $selection === null, 404);
        $items = collect([...$result->items(), $selection])->filter()->unique('id');
        $projects = $this->projects->sharedProjects($organization->id, array_values($items->pluck('project_id')->map(fn ($id): int => (int) $id)->unique()->all()));
        $projectMap = [];
        $accounts = [];
        foreach ($projects as $project) {
            $projectMap[$project->id] = $project;
            $accounts[$project->id] = $project->accountId;
        }
        $verified = $this->eligibility->verifiedProjects($organization->id, $accounts);
        $contacts = $this->eligibility->contactAccounts($organization->id, array_values($items->pluck('contact_id')->map(fn ($id): int => (int) $id)->unique()->all()));
        $row = static function (stdClass $item) use ($projectMap, $verified, $contacts): array {
            $project = $projectMap[$item->project_id] ?? null;
            $safe = $project !== null && isset($verified[$item->project_id]) && ($contacts[$item->contact_id] ?? null) === $project->accountId;

            return ['id' => (int) $item->id, 'name' => $item->name, 'email' => $item->email, 'project' => $safe ? $project->name : null,
                'state' => $item->state, 'canApprove' => (bool) $item->can_approve,
                'issuedAt' => Carbon::parse($item->created_at)->toIso8601String(),
                'expiresAt' => Carbon::parse($item->expires_at)->toIso8601String(),
                'accessExpiresAt' => $item->access_expires_at === null ? null : Carbon::parse($item->access_expires_at)->toIso8601String()];
        };
        $stats = [];
        foreach (['pending', 'accepted', 'revoked', 'expired'] as $key) {
            $stats[$key] = (int) ($counts[$key] ?? 0);
        }

        return ['stats' => ['all' => array_sum($stats)] + $stats, 'rows' => array_map($row, $result->items()), 'selected' => $selection === null ? null : $row($selection),
            'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage(), 'search' => $search, 'state' => $state];
    }
}
