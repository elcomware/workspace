<?php

namespace Modules\Marketing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Marketing\Models\Campaign;

final class CreateCampaign
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     name: string,
     *     channel: string,
     *     owner_id: int,
     *     budget: string|float|int,
     *     currency: string,
     *     starts: string,
     *     ends: string|null,
     *     article_id?: int|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Campaign
    {
        $owner = Membership::query()
            ->where('organization_id', $organization->id)
            ->whereKey($data['owner_id'])
            ->first();

        if (! $owner instanceof Membership) {
            throw ValidationException::withMessages([
                'owner_id' => __('Selected owner must belong to this organisation.'),
            ]);
        }

        $starts = Carbon::parse($data['starts'])->toDateString();
        $ends = $data['ends'] !== null && trim($data['ends']) !== ''
            ? Carbon::parse($data['ends'])->toDateString()
            : null;

        if ($ends !== null && $ends < $starts) {
            throw ValidationException::withMessages([
                'ends' => __('Campaign end date must be on or after the start date.'),
            ]);
        }

        $budget = number_format((float) $data['budget'], 4, '.', '');
        if ((float) $budget < 0) {
            throw ValidationException::withMessages([
                'budget' => __('Campaign budget cannot be negative.'),
            ]);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $owner, $budget, $starts, $ends): Campaign {
            $campaign = Campaign::create([
                'organization_id' => $organization->id,
                'name' => trim($data['name']),
                'channel' => trim($data['channel']),
                'owner_id' => $owner->id,
                'budget' => $budget,
                'currency' => Str::upper(trim($data['currency'])),
                'starts' => $starts,
                'ends' => $ends,
                'status' => 'planned',
                'article_id' => $data['article_id'] ?? null,
            ]);

            $this->audit->record(
                $organization,
                $actor,
                'marketing.campaign.created',
                'campaign',
                $campaign->id,
                [
                    'name' => $campaign->name,
                    'channel' => $campaign->channel,
                    'currency' => $campaign->currency,
                ],
            );

            return $campaign;
        });
    }
}
