<?php

namespace App\Contracts\Catalogue;

use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;

/** Commercial terms are prepared, not available to buy. No payment or access authority. */
final readonly class PreparedDigitalOffer
{
    public function __construct(
        public PurchaseSnapshot $purchase,
        public ?DigitalRelease $release,
        public ?DigitalCapability $capability,
        public ?int $durationDays,
        public ?string $outputFormat,
        public ?int $generationQuota,
    ) {}

    /** The protocol is explicit so adding DTO fields cannot silently change a v1 acceptance. */
    public function intentFingerprint(): string
    {
        $p = $this->purchase;
        $r = $this->release;
        $c = $this->capability;
        $canonical = [
            'elcomware-digital-intent-v1',
            [
                $p->id, $p->organizationId, $p->offerId, $p->offerCode, $p->titleEn, $p->titleFr,
                $p->mode->value, $p->fulfilment->value, $p->sellerId, $p->currency, $p->minorUnits,
                $p->net, $p->taxRate, $p->tax, $p->total, $p->taxPolicy, $p->termsVersion,
                $p->termsEn, $p->termsFr, $p->scopeEn, $p->scopeFr, $p->publicationHash,
                $p->effectiveFrom, $p->effectiveTo,
            ],
            $r === null ? null : [
                $r->id, $r->organizationId, $r->versionId, $r->assetId, $r->revision,
                $r->sha256, $r->bytes, $r->mediaType, $r->label,
            ],
            $c === null ? null : [$c->kind->value, $c->key, $c->version, $c->label, $c->maxDurationDays, $c->formats],
            $this->durationDays, $this->outputFormat, $this->generationQuota,
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
