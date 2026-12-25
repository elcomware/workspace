<?php

namespace App\Contracts\Delivery;

use App\Models\Membership;
use App\Models\Organization;

final class NullPersonalWorkDesk implements PersonalWorkDesk
{
    public function read(Organization $org, Membership $member, string $today, string $filter, int $page, int $assignedPage, ?int $focus, ?string $agendaMonth = null): array
    {
        return ['portfolio' => new Portfolio, 'assigned_total' => 0, 'assigned_page' => 1, 'assigned_last_page' => 1, 'personal' => ['items' => [], 'total' => 0, 'page' => 1, 'last_page' => 1, 'filter' => $filter]];
    }
}
