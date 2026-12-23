<?php

namespace App\Contracts\Calendar;

final readonly class CalendarViewer
{
    /** @param list<string> $permissions */
    public function __construct(
        public int $organizationId,
        public string $organizationSlug,
        public int $membershipId,
        private array $permissions,
    ) {}

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true) || in_array('access.manage', $this->permissions, true);
    }

    /** @param array<string, int|string> $query */
    public function url(string $path, array $query = []): string
    {
        return '/work/'.rawurlencode($this->organizationSlug).'/'.$path.($query === [] ? '' : '?'.http_build_query($query));
    }
}
