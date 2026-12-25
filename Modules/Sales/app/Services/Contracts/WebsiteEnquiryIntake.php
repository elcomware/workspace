<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Marketing\CampaignDirectory;
use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedOffers;
use App\Contracts\Publishing\SiteContent;
use App\Contracts\Publishing\SiteSummary;
use App\Contracts\Sales\EnquiryIntake;
use App\Contracts\Sales\EnquirySubmissionConflict;
use App\Contracts\Sales\FixedRequestUnavailable;
use App\Contracts\Sales\PublicEnquiry;
use App\Contracts\Sales\ReceivedEnquiry;
use App\Models\Organization;
use App\Support\PublicFixedRequest;
use App\Support\PublicOfferRoute;
use App\Support\PublicSiteRoutes;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Models\Enquiry;

/** Records submissions from the public website as sales enquiries. */
final class WebsiteEnquiryIntake implements EnquiryIntake
{
    public function __construct(
        private readonly CaptureEnquiry $capture,
        private readonly SiteContent $sites,
        private readonly CampaignDirectory $campaigns,
        private readonly PublishedOffers $publishedOffers,
        private readonly Encrypter $encryption,
        private readonly PurchasableOffers $purchases,
    ) {}

    public function receive(string $organizationSlug, PublicEnquiry $enquiry): ?ReceivedEnquiry
    {
        $organization = Organization::query()->where('slug', $organizationSlug)->first();

        if (! $organization instanceof Organization) {
            return null;
        }

        $tracking = $enquiry->attribution;
        $attribution = $tracking === null ? null : array_filter([
            'language' => $tracking->language,
            'page' => $tracking->page,
            'source_page' => $tracking->sourcePage,
            'source_language' => $tracking->sourceLanguage,
            'utm_source' => $tracking->utmSource,
            'utm_medium' => $tracking->utmMedium,
            'utm_campaign' => $tracking->utmCampaign,
            'referrer_origin' => $tracking->referrerOrigin,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
        // LiveWebsite selects the first site by ID, independent of its editable display name.
        $sites = array_map(static fn (SiteSummary $site): int => $site->id, $this->sites->sites($organization->id));
        $campaign = $tracking?->campaignCode;
        $requested = array_values(array_unique($enquiry->offerIds));
        sort($requested, SORT_STRING);
        $offerAlias = PublicSiteRoutes::offerAlias($tracking?->sourcePage);
        $published = $requested !== [] || $offerAlias !== null ? $this->publishedOffers->entries($organization->id) : [];
        $resolvedOffers = $this->verifiedOfferIds($published, $requested);

        $brief = array_intersect_key($enquiry->details, array_flip(['service', 'goal', 'timeframe', 'budget']));
        $brief['source'] = 'Website';
        $data = [
            'site_id' => $sites === [] ? null : min($sites),
            'contact_id' => null,
            'campaign_id' => $campaign === null ? null : $this->campaigns->resolvePublicCode($organization->id, $campaign),
            'sender' => trim($enquiry->sender),
            'email' => strtolower(trim($enquiry->email)),
            'phone' => $enquiry->phone,
            'organisation' => $enquiry->organisation,
            'channel' => $enquiry->channel,
            'needs' => trim($enquiry->needs),
            'brief' => $brief + ['offers' => $resolvedOffers],
            'attribution' => $attribution,
            'answers' => [],
        ];

        if ($enquiry->requestId !== null) {
            // Fingerprint the submitted payload, not mutable campaign/catalogue lookups.
            // The HMAC is kept server-side; it does not expose raw contact details or become a token.
            $canonical = [
                $organization->id, $data['sender'], $data['email'], $data['phone'], $data['organisation'],
                $data['channel'], $data['needs'], $brief, $requested, $attribution, $campaign,
            ];
            if ($enquiry->fixedRequest !== null) {
                // A caller's reviewed version is part of the replay identity, not a price.
                $canonical[] = [$enquiry->fixedRequest->code, $enquiry->fixedRequest->version, $enquiry->fixedRequest->language];
            }
            $data['public_submission'] = [
                'id' => $enquiry->requestId,
                'digest' => hash_hmac('sha256', json_encode($canonical, JSON_THROW_ON_ERROR), $this->encryption->getKey()),
            ];
        }

        // Validate the claimed offer route against current publication after the
        // fingerprint. Retiring an offer must not change a legitimate retry's digest.
        if ($offerAlias !== null && $attribution !== null) {
            $source = PublicOfferRoute::find($published, $offerAlias);
            if ($source !== null && in_array($tracking->sourceLanguage, PublicOfferRoute::languages($source), true)) {
                $attribution['source_offer_id'] = $source->catalogueId();
            } else {
                unset($attribution['source_page'], $attribution['source_language']);
            }
            $data['attribution'] = $attribution;
        }

        if ($enquiry->fixedRequest === null) {
            $record = $this->capture->handle($organization, null, $data);

            return new ReceivedEnquiry($record->id, $record->status);
        }

        return DB::transaction(function () use ($organization, $enquiry, $data, $published): ReceivedEnquiry {
            $reference = $enquiry->fixedRequest;
            $submission = $data['public_submission'] ?? null;
            if ($submission === null) {
                throw new FixedRequestUnavailable;
            }
            $existing = $this->replay($organization->id, $submission);
            if ($existing !== null) {
                return $existing;
            }

            $policy = $this->purchases->lock($organization->id, $reference->code, $organization->currency, now()->toDateString());
            // A concurrent identical submit may have committed while obtaining the offer lock.
            $existing = $this->replay($organization->id, $submission);
            if ($existing !== null) {
                return $existing;
            }
            $entry = PublicOfferRoute::find($published, $reference->code);
            if ($policy === null || ! PublicFixedRequest::eligible($policy)
                || $entry === null || $policy->organizationId !== $organization->id
                || $policy->offerId !== $entry->catalogueId() || $policy->offerCode !== $reference->code
                || ! in_array($reference->language, PublicOfferRoute::languages($entry), true)
                || ! hash_equals(PublicFixedRequest::version($policy, $this->encryption), $reference->version)) {
                throw new FixedRequestUnavailable;
            }

            // Use the verified published related service for the staff brief.
            $service = $entry->published['service'] ?? null;
            if (in_array($service, ['identity', 'technology', 'environment'], true)) {
                $data['brief']['service'] = $service;
            }
            $data['fixed_request'] = [
                'snapshot' => PublicFixedRequest::snapshot($policy),
                'language' => $reference->language,
            ];
            $record = $this->capture->handle($organization, null, $data);

            return new ReceivedEnquiry($record->id, $record->status);
        });

    }

    /** @param array{id: string, digest: string} $submission */
    private function replay(int $organizationId, array $submission): ?ReceivedEnquiry
    {
        $record = Enquiry::query()->where('organization_id', $organizationId)
            ->where('public_request_id', $submission['id'])->first();
        if ($record === null) {
            return null;
        }
        if ($record->public_request_digest === null || ! hash_equals($record->public_request_digest, $submission['digest'])) {
            throw new EnquirySubmissionConflict;
        }

        return new ReceivedEnquiry($record->id, $record->status);
    }

    /** @param list<PublishedEntry> $published
     * @param  list<string>  $requested
     * @return list<int>
     */
    private function verifiedOfferIds(array $published, array $requested): array
    {
        if ($requested === []) {
            return [];
        }
        $wanted = array_fill_keys($requested, true);
        $verified = [];
        foreach ($published as $offer) {
            if ($offer->kind !== 'offer' || ! isset($wanted[$offer->id])) {
                continue;
            }
            // The publication identifies the exact record. Never attach
            // another raw code merely because its public spelling matches.
            if (array_key_exists($offer->id, $verified)) {
                $verified[$offer->id] = null;
            } else {
                $id = $offer->catalogueId();
                $verified[$offer->id] = $id !== null && $id > 0 ? $id : null;
            }
        }

        return array_values(array_unique(array_filter($verified, is_int(...))));
    }
}
