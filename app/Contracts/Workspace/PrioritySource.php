<?php

namespace App\Contracts\Workspace;

/**
 * A module's contribution to the member's daily priorities.
 *
 * Area contracts that own actionable work (Delivery tasks, Sales follow-ups,
 * Support tickets, invoices…) extend this interface, so one binding per
 * module both answers the area's read model and feeds the priority list.
 * Implementations must only return items the member in the context may see.
 */
interface PrioritySource
{
    /** @return list<PriorityItem> */
    public function priorities(PriorityContext $context): array;
}
