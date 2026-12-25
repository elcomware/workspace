<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\StageHistory;
use Modules\Sales\Services\FixedRequestOrderSource;

final class ConvertEnquiryToOpportunity
{
    public function __construct(
        private readonly EnsureDefaultPipeline $ensurePipeline,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Locks the enquiry row and guarantees at most one opportunity per enquiry.
     * Re-running on an already-converted enquiry returns the existing opportunity.
     *
     * @param  array{
     *     account_id: int|null,
     *     account_name: string|null,
     *     stage_id: int|null,
     *     owner_id: int|null,
     *     title: string|null,
     *     outputs: string|null,
     *     forecast: string|float|int,
     *     currency: string|null,
     *     expected_close: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Enquiry $enquiry, array $data): Opportunity
    {
        return DB::transaction(function () use ($organization, $actor, $enquiry, $data): Opportunity {
            $locked = Enquiry::query()
                ->where('organization_id', $organization->id)
                ->whereKey($enquiry->id)
                ->lockForUpdate()
                ->firstOrFail();

            $linkedAccount = FixedRequestOrderSource::linkedAccount($organization->id, $locked->id);
            if ($linkedAccount !== null && $data['account_id'] !== null && $data['account_id'] !== $linkedAccount) {
                throw ValidationException::withMessages(['account_id' => __('Choose the client account already associated with this enquiry.')]);
            }

            $existing = Opportunity::query()
                ->where('organization_id', $organization->id)
                ->where('enquiry_id', $locked->id)
                ->first();

            if ($existing instanceof Opportunity) {
                if ($linkedAccount !== null && $existing->account_id !== $linkedAccount) {
                    throw ValidationException::withMessages(['account_id' => __('Choose the client account already associated with this enquiry.')]);
                }

                return $existing;
            }

            $ownerId = $data['owner_id'] ?? $actor->id;
            if (! Membership::query()->where('organization_id', $organization->id)->whereKey($ownerId)->exists()) {
                throw ValidationException::withMessages([
                    'owner_id' => 'Selected owner must belong to this organisation.',
                ]);
            }

            $account = $linkedAccount === null
                ? $this->resolveAccount($organization, $ownerId, $locked, $data['account_id'], $data['account_name'])
                : $this->resolveLinkedOrderAccount($organization, $locked, $linkedAccount);
            $contact = $this->resolveContact($organization, $account, $locked);

            if ($locked->contact_id === null) {
                $locked->forceFill(['contact_id' => $contact->id])->save();
            }

            $pipeline = $this->ensurePipeline->handle($organization);
            $stage = $this->resolveStage($organization, $pipeline->id, $data['stage_id']);

            $title = $data['title'] !== null && trim($data['title']) !== ''
                ? Str::limit(trim($data['title']), 180, '')
                : Str::limit($account->name.' — '.Str::words($locked->needs, 6, ''), 180, '');

            $currency = $data['currency'] !== null && trim($data['currency']) !== ''
                ? Str::upper(trim($data['currency']))
                : $organization->currency;

            $opportunity = Opportunity::create([
                'organization_id' => $organization->id,
                'account_id' => $account->id,
                'contact_id' => $contact->id,
                'enquiry_id' => $locked->id,
                'stage_id' => $stage->id,
                'owner_id' => $ownerId,
                'title' => $title,
                'needs' => $locked->needs,
                'outputs' => $data['outputs'] !== null && trim($data['outputs']) !== '' ? trim($data['outputs']) : 'To be confirmed in discovery.',
                'forecast' => number_format(max(0.0, (float) $data['forecast']), 4, '.', ''),
                'currency' => $currency,
                'expected_close' => $data['expected_close'] !== null && trim($data['expected_close']) !== '' ? $data['expected_close'] : null,
            ]);

            StageHistory::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'stage_id' => $stage->id,
                'changed_by' => $actor->id,
                'entered_at' => now(),
                'exited_at' => null,
            ]);

            $locked->forceFill(['status' => 'converted'])->save();

            $this->audit->record(
                $organization,
                $actor,
                'sales.enquiry.converted',
                'opportunity',
                $opportunity->id,
                [
                    'enquiry_id' => $locked->id,
                    'account_id' => $account->id,
                    'contact_id' => $contact->id,
                    'stage_id' => $stage->id,
                ],
            );

            return $opportunity;
        });
    }

    private function resolveLinkedOrderAccount(Organization $organization, Enquiry $enquiry, int $accountId): Account
    {
        $account = Account::query()->where('organization_id', $organization->id)->whereKey($accountId)->lockForUpdate()->first();
        if (! $account instanceof Account || $account->status !== 'active') {
            throw ValidationException::withMessages(['account_id' => __('Choose an active client account.')]);
        }
        if ($enquiry->contact_id !== null && ! Contact::query()->where('organization_id', $organization->id)
            ->where('account_id', $account->id)->whereKey($enquiry->contact_id)->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['account_id' => __('Choose the client account already associated with this enquiry.')]);
        }

        return $account;
    }

    private function resolveAccount(
        Organization $organization,
        int $ownerId,
        Enquiry $enquiry,
        ?int $accountId,
        ?string $accountName,
    ): Account {
        if ($accountId !== null) {
            $account = Account::query()
                ->where('organization_id', $organization->id)
                ->whereKey($accountId)
                ->first();

            if (! $account instanceof Account) {
                throw ValidationException::withMessages([
                    'account_id' => 'Selected account does not belong to this organisation.',
                ]);
            }

            return $account;
        }

        if ($enquiry->contact_id !== null) {
            $linkedContact = Contact::query()
                ->where('organization_id', $organization->id)
                ->whereKey($enquiry->contact_id)
                ->with('account')
                ->first();

            if ($linkedContact instanceof Contact && $linkedContact->account instanceof Account) {
                return $linkedContact->account;
            }
        }

        $resolvedName = $accountName !== null && trim($accountName) !== ''
            ? Str::limit(trim($accountName), 180, '')
            : Str::limit($enquiry->sender, 180, '');

        $matched = Account::query()
            ->where('organization_id', $organization->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($resolvedName)])
            ->first();

        if ($matched instanceof Account) {
            return $matched;
        }

        return Account::create([
            'organization_id' => $organization->id,
            'name' => $resolvedName,
            'kind' => 'client',
            'status' => 'prospect',
            'owner_id' => $ownerId,
        ]);
    }

    private function resolveContact(Organization $organization, Account $account, Enquiry $enquiry): Contact
    {
        if ($enquiry->contact_id !== null) {
            $linked = Contact::query()
                ->where('organization_id', $organization->id)
                ->where('account_id', $account->id)
                ->whereKey($enquiry->contact_id)
                ->first();

            if ($linked instanceof Contact) {
                return $linked;
            }
        }

        $matched = Contact::query()
            ->where('organization_id', $organization->id)
            ->where('account_id', $account->id)
            ->whereRaw('LOWER(email) = ?', [strtolower($enquiry->email)])
            ->first();

        if ($matched instanceof Contact) {
            return $matched;
        }

        return Contact::create([
            'organization_id' => $organization->id,
            'account_id' => $account->id,
            'name' => Str::limit($enquiry->sender, 160, ''),
            'email' => strtolower($enquiry->email),
        ]);
    }

    private function resolveStage(Organization $organization, int $pipelineId, ?int $stageId): PipelineStage
    {
        if ($stageId !== null) {
            $stage = PipelineStage::query()
                ->where('organization_id', $organization->id)
                ->whereKey($stageId)
                ->first();

            if (! $stage instanceof PipelineStage) {
                throw ValidationException::withMessages([
                    'stage_id' => 'Selected stage does not belong to this organisation.',
                ]);
            }

            return $stage;
        }

        return PipelineStage::query()
            ->where('organization_id', $organization->id)
            ->where('pipeline_id', $pipelineId)
            ->orderBy('position')
            ->firstOrFail();
    }
}
