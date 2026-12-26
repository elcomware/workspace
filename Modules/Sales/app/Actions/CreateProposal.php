<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\CatalogueOffer;
use App\Contracts\Catalogue\OfferCatalogue;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Models\ProposalLine;

final class CreateProposal
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly AccessControl $access,
        private readonly OfferCatalogue $catalogue,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * Creates a versioned proposal revision and snapshots its line items.
     * When an offer_id is supplied without unit_price, the active OfferPrice is snapshotted.
     *
     * @param  array{
     *     reference?: string|null,
     *     currency: string,
     *     status: string,
     *     expires_on: string,
     *     terms: string,
     *     title?: string|null,
     *     lines: array<int, array{
     *         offer_id: int|null,
     *         description: string|null,
     *         quantity: string|float|int,
     *         unit_price: string|float|int|null,
     *         tax_rate: string|float|int,
     *     }>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Opportunity $opportunity, array $data, bool $requireExistingReference = false): Proposal
    {
        if ($opportunity->organization_id !== $organization->id) {
            abort(404);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one deliverable line to the proposal.',
            ]);
        }

        $currency = Str::upper(trim($data['currency']));
        $status = in_array($data['status'], ['draft', 'sent', 'rejected', 'expired'], true) ? $data['status'] : 'draft';
        $expiresOn = Carbon::parse($data['expires_on'])->toDateString();

        return DB::transaction(function () use ($organization, $actor, $opportunity, $data, $currency, $status, $expiresOn, $requireExistingReference): Proposal {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.proposals.view');
            $operation = $requireExistingReference && trim((string) ($data['reference'] ?? '')) !== '' ? 'sales.proposals.update' : 'sales.proposals.create';
            $actor = $this->access->lockGlobalPermission($organization, $actor, $operation);
            if ($status === 'sent') {
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.proposals.share');
            }
            // Revision numbers are organization + reference scoped, even across opportunities.
            // Lock the stable parent before numbering or reading MAX; there may be no proposal yet.
            $parent = Organization::query()->whereKey($organization->id);
            if (DB::connection()->getDriverName() === 'pgsql') {
                // Serialize revision allocation without blocking unrelated foreign-key reads.
                $parent->lock('for no key update')->firstOrFail(['id']);
            } else {
                $parent->lockForUpdate()->firstOrFail(['id']);
            }

            $reference = Str::upper(trim((string) ($data['reference'] ?? '')));
            if ($reference === '') {
                $reference = $this->numbers->next($organization->id, 'proposal', now()->toDateString());
            } elseif ($requireExistingReference && ! Proposal::query()
                ->where('organization_id', $organization->id)
                ->where('opportunity_id', $opportunity->id)
                ->where('reference', $reference)
                ->exists()) {
                throw ValidationException::withMessages([
                    'reference' => 'Choose an existing proposal for this opportunity.',
                ]);
            }

            $maxRevision = Proposal::query()
                ->where('organization_id', $organization->id)
                ->where('reference', $reference)
                ->max('revision');

            $revision = (is_numeric($maxRevision) ? (int) $maxRevision : 0) + 1;

            $proposal = Proposal::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'reference' => $reference,
                'revision' => $revision,
                'currency' => $currency,
                'status' => $status,
                'expires_on' => $expiresOn,
                'terms' => trim($data['terms']),
                'title' => isset($data['title']) && trim($data['title']) !== '' ? Str::limit(trim($data['title']), 250, '') : null,
                'approval_id' => null,
            ]);

            $position = 1;
            foreach ($data['lines'] as $line) {
                $offerId = $line['offer_id'];
                $offer = null;

                if ($offerId !== null) {
                    $offer = $this->catalogue->find($organization->id, $offerId);

                    if (! $offer instanceof CatalogueOffer) {
                        throw ValidationException::withMessages([
                            'lines' => 'Selected catalogue offer does not belong to this organisation.',
                        ]);
                    }
                }

                $quantityFloat = (float) $line['quantity'];
                if ($quantityFloat <= 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'Line quantity must be greater than zero.',
                    ]);
                }

                $taxRateFloat = (float) $line['tax_rate'];
                if ($taxRateFloat < 0 || $taxRateFloat > 100) {
                    throw ValidationException::withMessages([
                        'lines' => 'Tax rate must be between 0 and 100 percent.',
                    ]);
                }

                $unitPrice = $line['unit_price'];
                if (($unitPrice === null || $unitPrice === '') && $offer instanceof CatalogueOffer) {
                    $unitPrice = $this->catalogue->currentPrice($organization->id, $offer->id, $currency) ?? '0.0000';
                }

                $description = $line['description'] !== null && trim($line['description']) !== ''
                    ? trim($line['description'])
                    : ($offer instanceof CatalogueOffer ? $offer->name : '');

                if ($description === '') {
                    throw ValidationException::withMessages([
                        'lines' => 'Each line requires a description or linked catalogue offer.',
                    ]);
                }

                ProposalLine::create([
                    'organization_id' => $organization->id,
                    'proposal_id' => $proposal->id,
                    'offer_id' => $offer?->id,
                    'description' => $description,
                    'quantity' => number_format($quantityFloat, 6, '.', ''),
                    'unit_price' => number_format(max(0.0, (float) ($unitPrice ?? 0)), 4, '.', ''),
                    'tax_rate' => number_format($taxRateFloat, 4, '.', ''),
                    'position' => $position++,
                ]);
            }

            $this->audit->record(
                $organization,
                $actor,
                'sales.proposal.created',
                'proposal',
                $proposal->id,
                [
                    'opportunity_id' => $opportunity->id,
                    'reference' => $proposal->reference,
                    'revision' => $proposal->revision,
                    'lines_count' => $position - 1,
                ],
            );

            return $proposal;
        });
    }
}
