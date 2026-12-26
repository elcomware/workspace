<?php

namespace Modules\Marketing\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Media\MediaSlots;
use App\Contracts\Publishing\ContentItem;
use App\Contracts\Publishing\SiteContent;
use App\Contracts\Sales\CampaignAttribution;
use App\Contracts\Sales\CampaignResult;
use App\Contracts\Sales\PageEnquiryAttribution;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Marketing\Models\Campaign;

final class MarketingDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly MemberDirectory $memberDirectory,
        private readonly CampaignAttribution $attribution,
        private readonly SiteContent $siteContent,
        private readonly PageEnquiryAttribution $pageAttribution,
        private readonly ProjectPortfolio $portfolio,
        private readonly MediaSlots $mediaSlots,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $campaigns = Campaign::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('starts')
            ->orderByDesc('id')
            ->get();

        $attributionAvailable = $this->attribution->isAvailable();
        $results = $attributionAvailable ? $this->attribution->byCampaign($organization->id) : [];
        $memberNames = $this->memberDirectory->displayNames($organization->id);
        $members = [];
        foreach ($memberNames as $id => $name) {
            $members[] = ['id' => $id, 'name' => $name];
        }

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('marketing.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $hasSignedResultsPermission = in_array('access.manage', $permissions, true) || $this->access->allowsPermissionCodes($permissions, 'sales.proposals.view') || in_array('finance.manage', $permissions, true);
        $canSeeSignedResults = $attributionAvailable && $hasSignedResultsPermission;
        $canSeeLinkedProjects = $canManage && $hasSignedResultsPermission
            && (in_array('delivery.manage', $permissions, true) || in_array('access.manage', $permissions, true));
        $signedContracts = $canSeeLinkedProjects && $attributionAvailable ? $this->attribution->signedCampaignContracts($organization->id) : null;
        $linkedProjects = $signedContracts !== null ? $this->portfolio->signedCampaignProjectCounts($organization->id, $signedContracts) : null;
        $signedResults = $canSeeSignedResults ? $this->attribution->signedByCampaign($organization->id) : [];
        $proposalEnquiries = $canSeeSignedResults ? $this->attribution->proposalEnquiriesByCampaign($organization->id) : [];

        $publicOrganization = config('app.public_site_organization', 'elcomware-studio');
        $canSharePublicLinks = $canManage && $organization->slug === $publicOrganization;
        $today = now()->toDateString();
        $activeCount = 0;
        $totalBudget = 0.0;
        $totalAttributed = 0;
        $totalConverted = 0;
        $rows = [];

        foreach ($campaigns as $campaign) {
            $starts = $campaign->starts->toDateString();
            $ends = $campaign->ends?->toDateString();
            $isActive = $starts <= $today && ($ends === null || $ends >= $today);
            if ($isActive) {
                $activeCount++;
            }
            $totalBudget += (float) $campaign->budget;
            $result = $results[$campaign->id] ?? null;
            $attributed = $result instanceof CampaignResult ? $result->enquiries : 0;
            $converted = $result instanceof CampaignResult ? $result->converted : 0;
            $totalAttributed += $attributed;
            $totalConverted += $converted;

            $rows[] = [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'channel' => $campaign->channel,
                'status' => match ($campaign->status) {
                    'ready' => 'Ready',
                    'complete' => 'Complete',
                    default => 'Planned',
                },
                'article_id' => $campaign->article_id,
                'version' => $campaign->planVersion(),
                'owner_id' => $campaign->owner_id,
                'owner_name' => $memberNames[$campaign->owner_id] ?? 'Member #'.$campaign->owner_id,
                'budget' => (string) $campaign->budget,
                'currency' => $campaign->currency,
                'starts' => $starts,
                'ends' => $ends,
                'active' => $isActive,
                'canShareEnquiryLink' => $canSharePublicLinks && $campaign->acceptsPublicEnquiries($today),
                'enquiries_count' => $attributionAvailable ? $attributed : null,
                'converted_count' => $attributionAvailable ? $converted : null,
                'proposal_enquiries_count' => $canSeeSignedResults ? ($proposalEnquiries[$campaign->id] ?? 0) : null,
                'linked_projects_count' => $linkedProjects !== null ? ($linkedProjects[$campaign->id] ?? 0) : null,
                'signed_results' => $canSeeSignedResults ? ($signedResults[$campaign->id] ?? []) : null,
            ];
        }

        $locale = app()->getLocale();
        $slots = $this->mediaSlots->all($organization->id);
        $articles = array_map(static function (ContentItem $item) use ($locale, $slots): array {
            $key = $item->publishedImageKeyFor($locale);
            $slot = $key !== null ? ($slots[$key] ?? null) : null;
            $thumbnail = $slot !== null && str_starts_with($slot->type, 'image/')
                ? ($slot->preview ?? ($slot->variants[array_key_first($slot->variants)] ?? $slot->url))
                : null;

            return [
                'id' => $item->id,
                'kind' => $item->kind,
                'title' => $item->titleFor($locale),
                'summary' => $item->summaryFor($locale),
                'published' => $item->published,
                'updated' => $item->updatedAt,
                'path' => $item->publicPath,
                'thumbnail' => $thumbnail,
            ];
        }, array_values(array_filter($this->siteContent->contentItems($organization->id), static fn (ContentItem $item): bool => $item->kind === 'article')));

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'campaigns' => $rows,
            'articles' => $articles,
            'today' => $today,
            'members' => $members,
            'stats' => [
                'active_campaigns' => $activeCount,
                'total_budget' => number_format($totalBudget, 2, '.', ''),
                'attributed_enquiries' => $attributionAvailable ? $totalAttributed : null,
                'total_enquiries' => $attributionAvailable ? $this->attribution->totalEnquiries($organization->id) : null,
                'converted_opportunities' => $attributionAvailable ? $totalConverted : null,
            ],
            'canManage' => $canManage,
            'pageResults' => $canManage ? $this->pageAttribution->contactSources($organization->id) : null,
            'attributionAvailable' => $attributionAvailable,
            'canSeeSignedResults' => $canSeeSignedResults,
            'canSeeLinkedProjects' => $canSeeLinkedProjects,
            'currentMemberId' => $membership->id,
        ];
    }
}
