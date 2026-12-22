<?php

namespace Modules\Publishing\Support;

use App\Contracts\Publishing\PublishedOffers;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Site;

/** Catalogue-backed callouts on the main public site's custom builder pages. */
final class PageBuilderOfferCta
{
    public const CODE = '/\A[a-z0-9][a-z0-9-]{0,79}\z/D';

    public function __construct(private readonly PublishedOffers $offers) {}

    /** @return list<array{code:string, en:string, fr:string}> */
    public function options(Organization $organization): array
    {
        if (! $this->isPublicOrganization($organization)) {
            return [];
        }

        $choices = [];
        foreach ($this->offers->entries($organization->id) as $entry) {
            if ($entry->kind !== 'offer' || preg_match(self::CODE, $entry->id) !== 1) {
                continue;
            }
            $english = $this->title($entry->published['en'] ?? null) ?? $entry->id;
            $choices[$entry->id] = [
                'code' => $entry->id,
                'en' => $english,
                'fr' => $this->title($entry->published['fr'] ?? null) ?? $english,
            ];
        }

        return array_values($choices);
    }

    /** @param list<array<string, mixed>> $sections */
    public function validate(Organization $organization, int $siteId, string $template, array $sections): void
    {
        $choices = null;
        foreach ($sections as $index => $section) {
            $code = $section['offerCode'] ?? null;
            if ($code === null || $code === '') {
                continue;
            }
            $validSection = ($section['kind'] ?? null) === 'callout'
                && trim((string) ($section['href'] ?? '')) === ''
                && is_string($code)
                && preg_match(self::CODE, $code) === 1;
            if (! $validSection || $template !== 'custom' || ! $this->isPublicOrganization($organization)) {
                throw ValidationException::withMessages([
                    'blocks.'.$index.'.offerCode' => __('Catalogue offers can only be used instead of a link in a public call to action.'),
                ]);
            }

            $choices ??= $this->choicesForSite($organization, $siteId);
            if (! isset($choices[$code])) {
                throw ValidationException::withMessages([
                    'blocks.'.$index.'.offerCode' => __('Choose an offer that is active and published in this catalogue.'),
                ]);
            }
        }
    }

    private function isPublicOrganization(Organization $organization): bool
    {
        return $organization->slug === config('app.public_site_organization', 'elcomware-studio');
    }

    /** @return array<string, bool> */
    private function choicesForSite(Organization $organization, int $siteId): array
    {
        $publicSite = Site::query()->where('organization_id', $organization->id)->orderBy('id')->value('id');

        return (int) $publicSite === $siteId ? array_fill_keys(array_column($this->options($organization), 'code'), true) : [];
    }

    private function title(mixed $copy): ?string
    {
        return is_array($copy) && is_string($copy['title'] ?? null) && trim($copy['title']) !== ''
            ? trim($copy['title'])
            : null;
    }
}
