<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\PersonalWorkDesk;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;

final class DeliveryPersonalWorkDesk implements PersonalWorkDesk
{
    public function __construct(private readonly DeliveryPortfolio $portfolio, private readonly PersonalTodos $todos) {}

    public function read(Organization $org, Membership $member, string $today, string $filter, int $page, int $assignedPage, ?int $focus, ?string $agendaMonth = null): array
    {
        return $this->portfolio->assigned($org->id, $member->id, $assignedPage, $focus) + [
            'personal' => $this->todos->desk($org, $member, $today, $filter, $page, $agendaMonth),
        ];
    }
}
