<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\ControlDomain;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectPhase;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;

final class CreateProject
{
    /** @var array<int, array{code: string, name: string}> */
    private const array DEFAULT_DOMAINS = [
        ['code' => 'scope', 'name' => 'Scope'],
        ['code' => 'schedule', 'name' => 'Schedule'],
        ['code' => 'cost', 'name' => 'Cost'],
        ['code' => 'quality', 'name' => 'Quality'],
        ['code' => 'risk', 'name' => 'Risk'],
    ];

    /** @var array<int, string> */
    private const array DEFAULT_PHASES = ['Initiation', 'Execution', 'Handover'];

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ClientAccounts $accounts,
        private readonly ClientContacts $contacts,
        private readonly MediaSpaces $mediaSpaces,
    ) {}

    /**
     * @param  array{
     *     account_id: int,
     *     contract_id: int|null,
     *     code: string,
     *     name: string,
     *     manager_id: int,
     *     status: string,
     *     starts: string,
     *     ends: string|null,
     *     currency: string,
     *     phases?: list<string>,
     *     stage?: string,
     *     description?: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Project
    {
        if (! $this->accounts->exists($organization->id, $data['account_id'])) {
            throw ValidationException::withMessages(['account_id' => 'Selected account does not belong to this organisation.']);
        }

        if ($data['contract_id'] !== null && ! $this->contacts->contractBelongsToAccount($organization->id, $data['contract_id'], $data['account_id'])) {
            throw ValidationException::withMessages(['contract_id' => 'Selected contract must belong to the same organisation and account.']);
        }

        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['manager_id'])->exists()) {
            throw ValidationException::withMessages(['manager_id' => 'Selected project manager must belong to this organisation.']);
        }

        $starts = Carbon::parse($data['starts'])->toDateString();
        $ends = $data['ends'] !== null && trim($data['ends']) !== '' ? Carbon::parse($data['ends'])->toDateString() : null;

        if ($ends !== null && $ends < $starts) {
            throw ValidationException::withMessages(['ends' => 'Project end date must be on or after the start date.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $starts, $ends): Project {
            $project = Project::create([
                'organization_id' => $organization->id,
                'account_id' => $data['account_id'],
                'contract_id' => $data['contract_id'],
                'code' => Str::upper(trim($data['code'])),
                'name' => trim($data['name']),
                'manager_id' => $data['manager_id'],
                'status' => trim($data['status']),
                'starts' => $starts,
                'ends' => $ends,
                'currency' => Str::upper(trim($data['currency'])),
                'stage' => $data['stage'] ?? self::stageFor($data['status']),
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            ]);

            (new EnsureStandardLanes)->handle($organization->id, $project->id);

            foreach (($data['phases'] ?? self::DEFAULT_PHASES) as $index => $phaseName) {
                ProjectPhase::create([
                    'organization_id' => $organization->id,
                    'project_id' => $project->id,
                    'name' => $phaseName,
                    'position' => $index + 1,
                    'starts' => $starts,
                    'ends' => $ends,
                ]);
            }

            if (! ControlDomain::query()->where('organization_id', $organization->id)->exists()) {
                foreach (self::DEFAULT_DOMAINS as $domain) {
                    ControlDomain::create([
                        'organization_id' => $organization->id,
                        'code' => $domain['code'],
                        'name' => $domain['name'],
                    ]);
                }
            }

            $this->mediaSpaces->ensureSpace(
                $organization->id,
                $project->manager_id,
                DeliveryMediaSpaces::definitionFor($project),
            );

            $this->audit->record($organization, $actor, 'delivery.project.created', 'project', $project->id, [
                'code' => $project->code,
                'account_id' => $project->account_id,
                'contract_id' => $project->contract_id,
            ]);

            return $project;
        });
    }

    /** Board stage for a delivery status. */
    public static function stageFor(string $status): string
    {
        return match (strtolower($status)) {
            'active' => 'Develop',
            'completed', 'closed' => 'Complete',
            default => 'Discover',
        };
    }
}
