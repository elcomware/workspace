<?php

namespace Modules\Portal\Services;

use App\Contracts\Delivery\ClientProject;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientContacts;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Models\PortalInvitation;

final class PortalGrantEligibility
{
    public const int MAX_PROJECTS = 128;

    public function __construct(private readonly ClientContacts $contacts) {}

    /** @return array<int,list<array{ClientProject,PortalAccess}>> */
    public function currentProjects(int $userId, ClientProjects $directory): array
    {
        $result = [];
        $grants = PortalAccess::query()->where('user_id', $userId)->with('organization')->active()->orderByDesc('id')->limit(self::MAX_PROJECTS)->get();
        foreach ($grants->groupBy('organization_id') as $orgId => $group) {
            $allowed = $group->keyBy('project_id');
            $accounts = $this->contactAccounts((int) $orgId, array_values($group->map(static fn (PortalAccess $grant): int => $grant->contact_id)->unique()->all()));
            $projects = $directory->sharedProjects((int) $orgId, array_values($group->pluck('project_id')->all()));
            $projectAccounts = [];
            foreach ($projects as $project) {
                if ($allowed->has($project->id)) {
                    $projectAccounts[$project->id] = $project->accountId;
                }
            }
            $verified = $this->verifiedProjects((int) $orgId, $projectAccounts);
            foreach ($projects as $project) {
                $grant = $allowed->get($project->id);
                if ($grant instanceof PortalAccess && $this->allows($grant, $project, $accounts, $verified)) {
                    $result[(int) $orgId][] = [$project, $grant];
                }
            }
        }

        return $result;
    }

    /**
     * Current account evidence for the requested external projection only.
     * A missing contact/provider or mismatch is unknown and
     * never a licence to disclose a project's possibly mixed client history.
     *
     * @param  array<int,int>  $projectAccounts
     * @return array<int,true>
     */
    public function verifiedProjects(int $organizationId, array $projectAccounts): array
    {
        if ($projectAccounts === [] || count($projectAccounts) > self::MAX_PROJECTS) {
            return [];
        }

        $safe = [];
        $batches = [];
        foreach ($projectAccounts as $project => $account) {
            $contactIds = $this->contacts->accountContactIdQuery($organizationId, $account);
            if ($contactIds === null) {
                continue;
            }

            $safe[$project] = true;
            foreach ([(new PortalAccess)->getTable(), (new PortalInvitation)->getTable()] as $table) {
                // The first retained contact outside the current tenant/account
                // disqualifies this project. Matching history is not returned.
                $mismatch = DB::query()->fromSub(
                    DB::table($table)->select('project_id')
                        ->where('organization_id', $organizationId)->where('project_id', $project)
                        ->whereNotExists(DB::query()->fromSub($contactIds, 'account_contacts')
                            ->selectRaw('1')->whereColumn('account_contacts.contact_id', $table.'.contact_id'))
                        ->limit(1),
                    'project_mismatch',
                );
                if (isset($batches[$table])) {
                    $batches[$table]->unionAll($mismatch);
                } else {
                    $batches[$table] = $mismatch;
                }
            }
        }

        foreach ($batches as $batch) {
            foreach ($batch->pluck('project_id') as $project) {
                unset($safe[(int) $project]);
            }
        }

        return $safe;
    }

    /** @param list<int> $contactIds
     * @return array<int,int>
     */
    public function contactAccounts(int $organizationId, array $contactIds): array
    {
        return $this->contacts->accountIdsForContacts($organizationId, $contactIds);
    }

    /**
     * @param  array<int,int>|null  $contactAccounts
     * @param  array<int,true>|null  $verifiedProjects
     */
    public function allows(PortalAccess $grant, ClientProject $project, ?array $contactAccounts = null, ?array $verifiedProjects = null): bool
    {
        if (! $grant->isActive() || ! $project->clientAccess || $grant->project_id !== $project->id) {
            return false;
        }

        $accountId = $contactAccounts === null
            ? $this->contacts->find($grant->organization_id, $grant->contact_id)?->accountId
            : ($contactAccounts[$grant->contact_id] ?? null);

        if ($accountId !== $project->accountId) {
            return false;
        }

        $verifiedProjects ??= $this->verifiedProjects($grant->organization_id, [$project->id => $project->accountId]);

        return isset($verifiedProjects[$project->id]);
    }
}
