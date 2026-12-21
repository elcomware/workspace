<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

/**
 * Public sites, brief questions and content items of an organisation.
 * Implemented by the Publishing module.
 */
#[Bind(NullSiteContent::class)]
interface SiteContent
{
    /** @return list<SiteSummary> Sites sorted by name. */
    public function sites(int $organizationId): array;

    /** @return list<BriefQuestion> Brief questions in creation order. */
    public function questions(int $organizationId): array;

    /** @return list<ContentItem> Pages and articles, most recently updated first. */
    public function contentItems(int $organizationId): array;
}
