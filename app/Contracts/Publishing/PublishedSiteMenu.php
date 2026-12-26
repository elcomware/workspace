<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedSiteMenu::class)]
interface PublishedSiteMenu
{
    /**
     * Public, localized menu projection. Null means no menu has ever been
     * configured/published for the site, not a published empty menu.
     *
     * @return array<string,mixed>|null
     */
    public function forSite(int $organizationId, string $organizationSlug, string $language): ?array;
}
