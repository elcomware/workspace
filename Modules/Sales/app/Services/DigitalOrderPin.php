<?php

namespace Modules\Sales\Services;

use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

/** Immutable accepted delivery facts, not current release eligibility or payment. */
final class DigitalOrderPin
{
    /** @return array<string,mixed> */
    public static function store(PreparedDigitalOffer $offer): array
    {
        return [
            'version' => $offer->accessWindow === null ? 1 : 2,
            'release' => $offer->release === null ? null : get_object_vars($offer->release),
            'capability' => $offer->capability === null ? null : [...get_object_vars($offer->capability), 'kind' => $offer->capability->kind->value],
            'durationDays' => $offer->durationDays, 'outputFormat' => $offer->outputFormat, 'generationQuota' => $offer->generationQuota,
            ...($offer->accessWindow === null ? [] : ['accessWindow' => $offer->accessWindow->facts()]),
        ];
    }

    public static function read(SalesOrder $order, SalesOrderLine $line): ?PreparedDigitalOffer
    {
        $pin = $line->digital_delivery;
        $total = $order->total;
        $kind = FulfilmentKind::tryFrom($line->fulfilment);
        if ($order->origin !== 'digital' || $order->status !== 'accepted' || $order->commerce_buyer_id === null
            || $order->requested_by !== null || $order->confirmed_by !== null || $order->confirmed_at !== null || $order->accepted_by !== null
            || $order->accepted_at === null || $order->buyer_accepted_on === null || $order->acceptance_reference !== $order->request_id
            || $order->cancelled_by !== null || $order->cancelled_at !== null || $order->cancellation_reason !== null
            || $order->revision !== 1 || ! is_string($order->buyer_email_fingerprint) || ! preg_match('/^v[0-9]+:[a-f0-9]{64}$/D', $order->buyer_email_fingerprint)
            || $line->origin !== 'digital' || $line->organization_id !== $order->organization_id || $line->sales_order_id !== $order->id
            || $pin === null || ! in_array($pin['version'] ?? null, [1, 2], true) || $kind === null || $kind === FulfilmentKind::Service
            || $line->net !== $order->net || $line->tax !== $order->tax || $line->total !== $order->total
            || ! is_numeric($total) || bccomp($total, '0', 4) <= 0) {
            return null;
        }
        $release = self::release($pin['release'] ?? null);
        $capability = self::capability($pin['capability'] ?? null);
        $duration = $pin['durationDays'] ?? null;
        $format = $pin['outputFormat'] ?? null;
        $quota = $pin['generationQuota'] ?? null;
        $valid = match ($kind) {
            FulfilmentKind::Software, FulfilmentKind::Template => $release !== null && $release->organizationId === $order->organization_id && $capability === null && $duration === null && $format === null && $quota === null,
            FulfilmentKind::Premium => $release === null && $capability?->kind === $kind && is_int($duration) && $duration > 0 && $capability->maxDurationDays !== null
                && $duration <= $capability->maxDurationDays && $format === null && $quota === null,
            FulfilmentKind::Generation => $release === null && $capability?->kind === $kind && $duration === null && is_string($format)
                && in_array($format, $capability->formats, true) && $quota === 1,
        };
        if (! $valid) {
            return null;
        }
        $window = $pin['version'] === 2 ? DigitalAccessWindow::read($pin['accessWindow'] ?? null, $kind, is_int($duration) ? $duration : null) : null;
        if (($pin['version'] === 2 && $window === null) || ($pin['version'] === 1 && array_key_exists('accessWindow', $pin))) {
            return null;
        }
        $snapshot = new PurchaseSnapshot(
            $line->purchase_policy_id, $order->organization_id, $line->offer_id, $line->offer_code, $line->title_en, $line->title_fr,
            PurchaseMode::Digital, $kind, $order->seller_id, $order->currency, $order->minor_units, $line->net, $line->tax_rate,
            $line->tax, $line->total, $line->tax_policy, $line->terms_version, $line->terms_en, $line->terms_fr, $line->scope_en,
            $line->scope_fr, $line->publication_hash, $line->effective_from->toDateString(), $line->effective_to?->toDateString(),
        );
        $prepared = new PreparedDigitalOffer($snapshot, $release, $capability, is_int($duration) ? $duration : null, is_string($format) ? $format : null, is_int($quota) ? $quota : null, $window);

        return hash_equals($order->request_hash, $prepared->intentFingerprint()) ? $prepared : null;
    }

    private static function release(mixed $data): ?DigitalRelease
    {
        if (! is_array($data)) {
            return null;
        }
        foreach (['id', 'organizationId', 'versionId', 'assetId', 'revision', 'bytes'] as $key) {
            if (! is_int($data[$key] ?? null) || $data[$key] < 1) {
                return null;
            }
        }
        foreach (['sha256', 'mediaType', 'label'] as $key) {
            if (! is_string($data[$key] ?? null)) {
                return null;
            }
        }

        return new DigitalRelease($data['id'], $data['organizationId'], $data['versionId'], $data['assetId'], $data['revision'], $data['sha256'], $data['bytes'], $data['mediaType'], $data['label']);
    }

    private static function capability(mixed $data): ?DigitalCapability
    {
        if (! is_array($data) || ! is_string($data['kind'] ?? null) || ! is_string($data['key'] ?? null) || ! is_string($data['version'] ?? null)
            || ! is_string($data['label'] ?? null) || ! is_array($data['formats'] ?? null) || ! array_is_list($data['formats'])
            || (isset($data['maxDurationDays']) && ! is_int($data['maxDurationDays']))) {
            return null;
        }
        $kind = FulfilmentKind::tryFrom($data['kind']);
        if ($kind === null) {
            return null;
        }
        $formats = [];
        foreach ($data['formats'] as $format) {
            if (! is_string($format)) {
                return null;
            }
            $formats[] = $format;
        }

        return new DigitalCapability($kind, $data['key'], $data['version'], $data['label'], $data['maxDurationDays'] ?? null, $formats);
    }
}
