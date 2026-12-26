<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\OfferPortfolio;
use App\Contracts\Delivery\ProjectBrief;
use App\Contracts\Delivery\ProjectIntake;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Numbering\ProjectAllocationLock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Services\ProjectEntryStages;

final class AcceptProposalAndSignContract
{
    public function __construct(
        private readonly ProjectIntake $intake,
        private readonly AccessControl $access,
        private readonly OfferPortfolio $portfolio,
        private readonly MoveOpportunityStage $moveStage,
        private readonly AuditTrail $audit,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * Locks the proposal, freezes it as accepted, creates one idempotent contract
     * for (organization_id, proposal_id), and advances the opportunity to Won.
     *
     * @param  array{
     *     contract_reference: string|null,
     *     starts: string,
     *     ends: string|null,
     *     entry_stage?: string|null,
     *     agreement_id: int|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Proposal $proposal, array $data): Contract
    {
        return DB::transaction(function () use ($organization, $actor, $proposal, $data): Contract {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.proposals.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.proposals.accept');
            // Acquire before the Contract account foreign key: the later project intake
            // and the client code edit must share the same lock order.
            ProjectAllocationLock::acquire($organization->id);
            $locked = Proposal::query()
                ->where('organization_id', $organization->id)
                ->whereKey($proposal->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingContract = Contract::query()
                ->where('organization_id', $organization->id)
                ->where('proposal_id', $locked->id)
                ->first();

            if ($existingContract instanceof Contract) {
                return $existingContract;
            }

            if (! in_array($locked->status, ['sent', 'shared'], true) || $locked->expires_on->toDateString() < now()->toDateString()) {
                throw ValidationException::withMessages([
                    'proposal' => 'Only a current shared proposal can be accepted.',
                ]);
            }

            $starts = Carbon::parse($data['starts'])->toDateString();
            $ends = $data['ends'] !== null && trim($data['ends']) !== ''
                ? Carbon::parse($data['ends'])->toDateString()
                : null;

            if ($ends !== null && $ends < $starts) {
                throw ValidationException::withMessages([
                    'ends' => 'Contract end date must be on or after the start date.',
                ]);
            }

            $agreementId = $data['agreement_id'];
            if ($agreementId !== null && ! app(MediaAssets::class)->exists($organization->id, (int) $agreementId)) {
                throw ValidationException::withMessages([
                    'agreement_id' => 'Selected agreement asset does not belong to this organisation.',
                ]);
            }

            $opportunity = Opportunity::query()
                ->where('organization_id', $organization->id)
                ->whereKey($locked->opportunity_id)
                ->lockForUpdate()
                ->firstOrFail();
            if (strtolower((string) $opportunity->stage()->value('name')) === 'lost') {
                throw ValidationException::withMessages(['proposal' => 'Reopen the enquiry before accepting a proposal.']);
            }

            $reference = $data['contract_reference'] !== null && trim($data['contract_reference']) !== ''
                ? Str::upper(Str::limit(trim($data['contract_reference']), 60, ''))
                : $this->numbers->next($organization->id, 'contract', $starts);

            $locked->forceFill(['status' => 'accepted'])->save();

            $contract = Contract::create([
                'organization_id' => $organization->id,
                'account_id' => $opportunity->account_id,
                'proposal_id' => $locked->id,
                'reference' => $reference,
                'starts' => $starts,
                'ends' => $ends,
                'signed_at' => now(),
                'agreement_id' => $agreementId,
            ]);

            $wonStage = PipelineStage::query()
                ->where('organization_id', $organization->id)
                ->whereRaw('LOWER(name) = ?', ['won'])
                ->orderBy('position')
                ->first();

            if ($wonStage instanceof PipelineStage) {
                $this->moveStage->handle($organization, $actor, $opportunity, $wonStage->id);
            }

            $this->audit->record(
                $organization,
                $actor,
                'sales.contract.signed',
                'contract',
                $contract->id,
                [
                    'proposal_id' => $locked->id,
                    'account_id' => $opportunity->account_id,
                    'reference' => $contract->reference,
                ],
            );

            $scope = [];
            foreach ($locked->lines as $line) {
                $scope[] = (float) $line->quantity.' × '.$line->description;
            }
            $service = $opportunity->brief['service'] ?? $opportunity->enquiry?->brief['service'] ?? null;
            $stages = (new ProjectEntryStages($this->portfolio, $organization->id))->forProposal($locked, $service);
            $stage = $data['entry_stage'] ?? $stages[0];
            if (! in_array($stage, $stages, true)) {
                throw ValidationException::withMessages(['entry_stage' => 'Choose a starting point from the agreed scope.']);
            }
            $this->intake->start(new ProjectBrief(
                $organization->id, $actor->id, $opportunity->owner_id, $opportunity->account_id, $contract->id,
                $locked->title ?? $opportunity->title, $opportunity->needs, $scope, $locked->terms, $locked->currency, $starts, $stage
            ));

            return $contract;
        });
    }
}
