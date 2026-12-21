<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\OfferPrice;

final class AddOfferPrice
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param array{
     *   currency: string,
     *   amount: string,
     *   effective_from: string,
     *   effective_to?: string|null,
     *   unit: string
     * } $data
     */
    public function handle(Organization $organization, Membership $actor, Offer $offer, array $data): OfferPrice
    {
        if ($offer->organization_id !== $organization->id) {
            abort(404);
        }

        $from = Carbon::parse($data['effective_from'])->toDateString();
        $to = isset($data['effective_to']) && trim($data['effective_to']) !== ''
            ? Carbon::parse($data['effective_to'])->toDateString()
            : null;
        $currency = Str::upper(trim($data['currency']));
        $unit = trim($data['unit']);

        if ($to !== null && $to < $from) {
            throw ValidationException::withMessages(['effective_to' => 'End date must be on or after the start date.']);
        }

        if ((float) $data['amount'] < 0) {
            throw ValidationException::withMessages(['amount' => 'Price amount cannot be negative.']);
        }

        return DB::transaction(function () use ($organization, $actor, $offer, $currency, $unit, $from, $to, $data): OfferPrice {
            Offer::query()->lockForUpdate()->findOrFail($offer->id);

            $overlapExists = OfferPrice::query()
                ->where('organization_id', $organization->id)
                ->where('offer_id', $offer->id)
                ->where('currency', $currency)
                ->where('unit', $unit)
                ->where(function ($query) use ($to): void {
                    if ($to !== null) {
                        $query->whereDate('effective_from', '<=', $to);
                    }
                })
                ->where(function ($query) use ($from): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $from);
                })
                ->exists();

            if ($overlapExists) {
                throw ValidationException::withMessages([
                    'effective_from' => 'This pricing window overlaps an existing price for the same currency and unit.',
                ]);
            }

            $price = OfferPrice::create([
                'organization_id' => $organization->id,
                'offer_id' => $offer->id,
                'currency' => $currency,
                'amount' => $data['amount'],
                'effective_from' => $from,
                'effective_to' => $to,
                'unit' => $unit,
            ]);

            $this->audit->record($organization, $actor, 'offer_price.created', 'offer_price', $price->id, [
                'offer_id' => $offer->id,
                'currency' => $currency,
                'amount' => $price->amount,
                'effective_from' => $from,
                'effective_to' => $to,
            ]);

            return $price;
        });
    }
}
