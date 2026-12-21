<?php

namespace Modules\Sales\Services;

use App\Contracts\Catalogue\OfferPortfolio;
use Modules\Sales\Models\Proposal;

/** Resolve linked offers first, then the original enquiry for bespoke work. */
final class ProjectEntryStages
{
    private const array SERVICES = ['identity' => 'Discover', 'technology' => 'Develop', 'environment' => 'Deploy'];

    /** @var array<int,string> */
    private array $byId = [];

    /** @var array<string,string> */
    private array $byName = [];

    public function __construct(OfferPortfolio $catalogue, int $organizationId)
    {
        foreach ($catalogue->activeOffers($organizationId) as $offer) {
            $stage = match (strtolower(trim($offer->group))) {
                'brand & identity', 'identity' => 'Discover',
                'websites, software & spaces', 'technology' => 'Develop',
                'installation & training', 'environment' => 'Deploy',
                default => null,
            };
            if ($stage !== null) {
                $this->byId[$offer->id] = $this->byName[$offer->name] = $stage;
            }
        }
    }

    /** @return non-empty-list<string> */
    public function forProposal(Proposal $proposal, mixed $service): array
    {
        $stages = [];
        foreach ($proposal->lines as $line) {
            $stage = $this->byId[$line->offer_id] ?? $this->byName[$line->description] ?? null;
            if ($stage !== null && ! in_array($stage, $stages, true)) {
                $stages[] = $stage;
            }
        }
        if ($stages !== []) {
            return $stages;
        }

        return is_string($service) && isset(self::SERVICES[$service])
            ? [self::SERVICES[$service]]
            : array_values(self::SERVICES);
    }
}
