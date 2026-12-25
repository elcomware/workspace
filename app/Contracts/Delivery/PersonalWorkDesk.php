<?php

namespace App\Contracts\Delivery;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullPersonalWorkDesk::class)]
interface PersonalWorkDesk
{
    /** @return array{portfolio:Portfolio,assigned_total:int,assigned_page:int,assigned_last_page:int,personal:array<string,mixed>} */
    public function read(Organization $org, Membership $member, string $today, string $filter, int $page, int $assignedPage, ?int $focus, ?string $agendaMonth = null): array;
}
