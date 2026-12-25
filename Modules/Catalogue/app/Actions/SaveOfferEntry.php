<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPrice;
use Modules\Catalogue\Models\OfferPublication;
use Modules\Catalogue\Models\ServiceGroup;
use Modules\Catalogue\Services\OfferEntries;
use Modules\Catalogue\Support\PublicOfferCode;

/**
 * Offers & pricing editor: saves the bilingual draft, publishes it (the
 * previous publication goes to history, the catalogue columns and the
 * current FCFA price follow the English copy) or takes the offer off the site.
 */
final class SaveOfferEntry
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array<string, mixed>  $content  validated prototype Content
     * @param  'draft'|'publish'|'hide'  $action
     */
    public function handle(Organization $organization, Membership $actor, ?Offer $offer, array $content, string $action): Offer
    {
        $content = OfferEntries::normalise($content, []);

        return DB::transaction(function () use ($organization, $actor, $offer, $content, $action): Offer {
            $offer ??= $this->create($organization, $actor, $content);
            abort_unless($offer->organization_id === $organization->id, 404);
            $offer = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            $offer->draft_content = $content;

            if ($action === 'publish') {
                $this->archive($organization, $actor, $offer);
                $en = $content['en'];
                $offer->fill([
                    'published_content' => $content,
                    'published_at' => now(),
                    'active' => true,
                    'group_id' => $this->group($organization, $content['service'])->id,
                    'name' => Str::limit($en['title'], 180, ''),
                    'description' => $en['summary'],
                    'before_sale' => $en['before'],
                    'after_sale' => $en['after'],
                ]);
                $this->price($organization, $offer, $content['price']);
            } elseif ($action === 'hide') {
                $this->archive($organization, $actor, $offer);
                $offer->fill(['published_content' => null, 'published_at' => null, 'active' => false]);
            }

            if ($action !== 'draft') {
                $offer->forceFill(['purchase_publication_token' => (string) Str::uuid()]);
            }
            $offer->updated_at = Carbon::now();
            $offer->save();

            $this->audit->record($organization, $actor, match ($action) {
                'publish' => 'offer.published',
                'hide' => 'offer.unpublished',
                default => 'offer.draft_saved',
            }, 'offer', $offer->id);

            return $offer;
        });
    }

    /** @param  array<string, mixed>  $content */
    private function create(Organization $organization, Membership $actor, array $content): Offer
    {
        $name = trim($content['en']['title'] ?: $content['fr']['title']) ?: 'Untitled offer';
        $base = Str::limit(Str::snake(Str::slug($name, ' ')) ?: 'offer', 40, '');
        PublicOfferCode::lock($organization);
        $code = $base;
        for ($n = 2; PublicOfferCode::inUse($organization, $code); $n++) {
            $code = $base.'_'.$n;
        }

        $offer = Offer::create([
            'organization_id' => $organization->id,
            'group_id' => $this->group($organization, $content['service'])->id,
            'code' => $code,
            'name' => Str::limit($name, 180, ''),
            'description' => $content['en']['summary'],
            'before_sale' => $content['en']['before'],
            'after_sale' => $content['en']['after'],
            'delivery_kind' => 'service',
            'active' => false,
        ]);
        $this->audit->record($organization, $actor, 'offer.created', 'offer', $offer->id, ['code' => $code]);

        return $offer;
    }

    private function archive(Organization $organization, Membership $actor, Offer $offer): void
    {
        if ($offer->published_content === null) {
            return;
        }
        OfferPublication::create([
            'organization_id' => $organization->id,
            'offer_id' => $offer->id,
            'content' => $offer->published_content,
            'author_id' => $actor->id,
            'replaced_at' => now(),
        ]);
    }

    /** The service group matching the prototype's service id (created on first use). */
    private function group(Organization $organization, string $service): ServiceGroup
    {
        $names = [
            'identity' => 'Brand & identity',
            'technology' => 'Websites, software & spaces',
            'environment' => 'Installation & training',
        ];

        return ServiceGroup::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'code' => $service],
            ['name' => $names[$service] ?? ucfirst($service), 'description' => $names[$service] ?? '', 'strategy' => 'independent'],
        );
    }

    /** Keeps one open-ended FCFA price per offer equal to the published starting fee. */
    private function price(Organization $organization, Offer $offer, int $amount): void
    {
        $today = now()->toDateString();
        $current = OfferPrice::query()
            ->where('organization_id', $organization->id)
            ->where('offer_id', $offer->id)
            ->where('currency', 'XOF')
            ->where('unit', 'project')
            ->whereNull('effective_to')
            ->orderByDesc('effective_from')
            ->first();
        if ($current !== null && (int) round((float) $current->amount) === $amount) {
            return;
        }
        if ($current !== null && $current->effective_from->toDateString() === $today) {
            $current->update(['amount' => $amount]);

            return;
        }
        $current?->update(['effective_to' => now()->subDay()->toDateString()]);
        OfferPrice::create([
            'organization_id' => $organization->id,
            'offer_id' => $offer->id,
            'currency' => 'XOF',
            'amount' => $amount,
            'effective_from' => $today,
            'effective_to' => null,
            'unit' => 'project',
        ]);
    }
}
