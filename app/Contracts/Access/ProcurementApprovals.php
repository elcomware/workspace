<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullProcurementApprovals::class)]
interface ProcurementApprovals
{
    public const string PURPOSE = 'procurement_order';

    /** @return list<array{id:int,name:string}> */
    public function reviewerChoices(Organization $org, Membership $actor): array;

    /**
     * @param  list<int>  $approvalIds
     * @return array<int,array{status:string,assigned:bool}>
     */
    public function statuses(Organization $org, Membership $actor, array $approvalIds): array;

    public function open(Organization $org, Membership $actor, int $reviewerId, string $binding): int;

    /** @return array{status:string,canDecide:bool}|null */
    public function assignedState(Organization $org, Membership $actor, int $approvalId, string $binding): ?array;

    public function decide(Organization $org, Membership $actor, int $approvalId, string $binding, string $decision, ?string $reason): string;
}
