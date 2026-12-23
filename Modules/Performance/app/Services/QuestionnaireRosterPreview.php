<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

final class QuestionnaireRosterPreview
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly ReviewRoster $rosters, private readonly ReviewStaffDirectory $staff, private readonly ReviewScopeDirectory $scopes) {}

    /**
     * Dated scope is the subject anchor; only currently active employees/accounts can act.
     *
     * @return array{fingerprint:string,targets:array<string,array{kind:string,id:int|null,manager_id:int|null,name:string}>,roles:list<array{role:string,performance:string,development:string}>,accounts:array<int,int>,reviewers:list<array{employee_id:int,name:string}>,representatives:list<int>}
     */
    public function handle(Organization $org, Membership $actor, int $versionId, string $date, string $scope, ?int $id, bool $descendants, string $mode): array
    {
        $this->authorizer->manager($org, $actor);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            || $date > now()->toDateString() || ! in_array($mode, ['individual', 'collective', 'both'], true) || ($scope === 'individual' && $mode !== 'individual')) {
            $this->invalid();
        }
        $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey($versionId)->firstOrFail();
        $anchor = $this->rosters->preview($org->id, $date, $scope, $id, $descendants);
        $today = now()->toDateString();
        $current = $date === $today ? $anchor : $this->rosters->preview($org->id, $today, $scope, $id, $descendants);
        if ($anchor === null || $current === null || count($anchor['subjects']) > 500 || count($current['subjects']) > 500 || count($current['reviewers']) > 2000) {
            $this->invalid();
        }
        $structure = $this->scopes->onDate($org->id, $today);
        $active = array_fill_keys($structure->activeMembershipIds, true);
        $employees = [];
        $accounts = [];
        $byMembership = [];
        $reviewers = [];
        foreach ($this->staff->onDate($org->id, $today) as $person) {
            $employees[$person->employeeId] = true;
            if ($person->membershipId !== null && isset($active[$person->membershipId])) {
                $accounts[$person->employeeId] = $person->membershipId;
                $byMembership[$person->membershipId] = $person->employeeId;
                $reviewers[] = ['employee_id' => $person->employeeId, 'name' => $person->name];
            }
        }
        ksort($accounts);
        $currentRows = array_column($current['subjects'], null, 'employee_id');
        $targets = [];
        if ($mode !== 'collective') {
            foreach ($anchor['subjects'] as $row) {
                $employee = $row['employee_id'];
                if (! isset($employees[$employee])) {
                    $this->invalid();
                }
                $targets['employee:'.$employee] = ['kind' => 'employee', 'id' => $employee, 'manager_id' => $currentRows[$employee]['manager_id'] ?? null, 'name' => $row['name']];
            }
        }
        $representatives = [];
        if ($mode !== 'individual') {
            $lead = match ($scope) {
                'team' => $structure->teams[$id]->leadMembershipId ?? null,
                'unit' => $structure->units[$id]->leadMembershipId ?? null,
                default => null,
            };
            $manager = $lead === null ? null : ($byMembership[$lead] ?? null);
            $name = match ($scope) {
                'team' => $structure->teams[$id]->name ?? '',
                'unit' => $structure->units[$id]->name ?? '',
                default => (string) $org->name,
            };
            $targets[$scope.($id === null ? '' : ':'.$id)] = ['kind' => $scope, 'id' => $id, 'manager_id' => $manager, 'name' => $name];
            $representatives = array_values(array_filter(array_keys($currentRows), fn (int $employee): bool => isset($accounts[$employee])));
            sort($representatives);
        }
        if ($targets === []) {
            $this->invalid();
        }
        ksort($targets);
        /** @var list<array{role:string,performance:string,development:string}> $roles */
        $roles = $version->definition['reviewers'];
        $fingerprint = hash('sha256', json_encode([$versionId, $mode, $anchor['fingerprint'], $current['fingerprint'], array_map(static fn (array $row): array => [$row['kind'], $row['id'], $row['manager_id']], $targets), $accounts, $representatives], JSON_THROW_ON_ERROR));

        return compact('fingerprint', 'targets', 'roles', 'accounts', 'reviewers', 'representatives');
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['roster' => __('Choose a valid current review roster.')]);
    }
}
