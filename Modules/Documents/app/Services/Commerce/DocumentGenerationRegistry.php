<?php

namespace Modules\Documents\Services\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalCapability;
use Illuminate\Support\Facades\Schema;

final class DocumentGenerationRegistry implements DigitalCapabilities
{
    /** @return array{version:string,review_reference:string,retention_minutes:int}|null */
    public function reviewed(int $organizationId, DocumentGenerationTemplate $template): ?array
    {
        $all = config($template->configuration());
        $entry = is_array($all) ? ($all[$organizationId] ?? null) : null;
        // Physical storage name retained for immutable G1 history.
        if ($organizationId < 1 || ! is_array($entry) || ($entry['version'] ?? null) !== $template->version() || ($entry['template_fingerprint'] ?? null) !== $template->fingerprint()
            || ! is_string($entry['review_reference'] ?? null) || ! preg_match('/^[A-Za-z0-9._:-]{3,100}$/D', $entry['review_reference'])
            || ! is_int($entry['retention_minutes'] ?? null) || $entry['retention_minutes'] < 15 || $entry['retention_minutes'] > 1440
            || ! Schema::hasTable('document_signature_payloads')) {
            return null;
        }

        return ['version' => $entry['version'], 'review_reference' => $entry['review_reference'], 'retention_minutes' => $entry['retention_minutes']];
    }

    public function find(int $organizationId, FulfilmentKind $kind, string $key, string $version): ?DigitalCapability
    {
        $template = DocumentGenerationTemplate::exact($key, $version);
        if ($kind !== FulfilmentKind::Generation || $template === null || $this->reviewed($organizationId, $template) === null) {
            return null;
        }

        return new DigitalCapability($kind, $key, $version, $template->label(), null, ['html']);
    }

    public function options(int $organizationId, FulfilmentKind $kind): array
    {
        $options = [];
        foreach (DocumentGenerationTemplate::cases() as $template) {
            $capability = $this->find($organizationId, $kind, $template->value, $template->version());
            if ($capability !== null) {
                $options[] = $capability;
            }
        }

        return $options;
    }
}
