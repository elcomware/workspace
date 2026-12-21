<?php

namespace App\Contracts\Workspace;

/**
 * One line of the "Daily priorities" list: a piece of open work a module
 * wants the member to see today.
 *
 * Ranking is done by the core {@see PriorityFeed}: blocked first, then
 * overdue, due today, urgent, awaiting review, then everything else.
 */
final readonly class PriorityItem
{
    /**
     * @param  string  $key  Stable unique key, e.g. "task-25".
     * @param  string  $group  Work type shown in the filter, e.g. "Tasks", "Proposals".
     * @param  string  $icon  lucide-react icon name used by the dashboard, e.g. "CircleDashed".
     * @param  string  $href  Where the item opens.
     * @param  string|null  $date  Due date, Y-m-d.
     * @param  int|null  $ownerMemberId  Responsible membership id ("Mine" filter).
     * @param  string|null  $blocker  Why the work is blocked, when it is.
     * @param  'Low'|'Medium'|'High'|null  $priority
     */
    public function __construct(
        public string $key,
        public string $group,
        public string $icon,
        public string $title,
        public string $detail,
        public string $href,
        public ?string $date = null,
        public ?int $ownerMemberId = null,
        public ?string $blocker = null,
        public bool $review = false,
        public bool $urgent = false,
        public ?string $priority = null,
    ) {}
}
