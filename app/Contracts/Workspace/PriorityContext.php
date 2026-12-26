<?php

namespace App\Contracts\Workspace;

/**
 * Who is asking for daily priorities, and on which calendar day.
 *
 * Every {@see PrioritySource} receives the same context so that each module
 * can decide, from the member's effective permission codes, which of its
 * records belong on that member's list (for example Sales only contributes
 * follow-ups to members holding the respective Sales resource read permission, while Delivery always
 * contributes the member's own tasks).
 */
final readonly class PriorityContext
{
    /**
     * @param  list<string>  $permissions  Effective permission codes, e.g. "delivery.manage".
     * @param  string  $today  The member's calendar day, Y-m-d.
     */
    public function __construct(
        public int $organizationId,
        public string $organizationSlug,
        public int $userId,
        public ?int $memberId,
        public array $permissions,
        public string $today,
    ) {}

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * Workspace URL of a module screen in this organisation, e.g. url('sales', 'proposals').
     *
     * @param  array<string, int|string|null>  $query
     */
    public function url(string $module, ?string $view = null, array $query = []): string
    {
        $query = array_filter(['view' => $view, ...$query], fn ($v) => $v !== null && $v !== '');

        return '/work/'.$this->organizationSlug.'/'.$module.($query ? '?'.http_build_query($query) : '');
    }
}
