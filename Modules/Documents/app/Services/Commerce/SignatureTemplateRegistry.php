<?php

namespace Modules\Documents\Services\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalCapability;
use Illuminate\Support\Facades\Schema;

final class SignatureTemplateRegistry implements DigitalCapabilities
{
    /** @return array{version:string,review_reference:string,retention_minutes:int}|null */
    public function reviewed(int $organizationId): ?array
    {
        $all = config('documents-commerce.reviewed_signatures');
        $entry = is_array($all) ? ($all[$organizationId] ?? null) : null;
        if ($organizationId < 1 || ! is_array($entry) || ($entry['version'] ?? null) !== SignatureRenderer::VERSION || ($entry['template_fingerprint'] ?? null) !== SignatureRenderer::TEMPLATE_FINGERPRINT
            || ! is_string($entry['review_reference'] ?? null) || ! preg_match('/^[A-Za-z0-9._:-]{3,100}$/D', $entry['review_reference'])
            || ! is_int($entry['retention_minutes'] ?? null) || $entry['retention_minutes'] < 15 || $entry['retention_minutes'] > 1440
            || ! Schema::hasTable('document_signature_payloads')) {
            return null;
        }

        return ['version' => $entry['version'], 'review_reference' => $entry['review_reference'], 'retention_minutes' => $entry['retention_minutes']];
    }

    public function find(int $organizationId, FulfilmentKind $kind, string $key, string $version): ?DigitalCapability
    {
        if ($kind !== FulfilmentKind::Generation || $key !== SignatureRenderer::KEY || $version !== SignatureRenderer::VERSION || $this->reviewed($organizationId) === null) {
            return null;
        }

        return new DigitalCapability($kind, $key, $version, 'HTML email signature', null, [SignatureRenderer::FORMAT]);
    }

    public function options(int $organizationId, FulfilmentKind $kind): array
    {
        $capability = $this->find($organizationId, $kind, SignatureRenderer::KEY, SignatureRenderer::VERSION);

        return $capability === null ? [] : [$capability];
    }
}
