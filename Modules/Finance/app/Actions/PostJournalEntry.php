<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderReceivablePolicy;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Finance\Services\AutomaticCheckoutExecutionPermit;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Finance\Services\Money;
use Modules\Finance\Services\OrderInvoiceEvidence;

/**
 * Posts a journal entry, or saves it as a draft (and posts a saved draft).
 *
 * Rules for a posted entry:
 * - the entry belongs to one legal entity; every account belongs to that entity, is active and is
 *   a detailed account (not a heading), and the currency is the entity's currency
 * - the fiscal period belongs to the entity, is open, and contains the date
 * - at least two lines; each line has exactly one positive side
 * - total debits equal total credits (compared as exact decimals)
 * A draft keeps the same checks except that it may be unbalanced and has no number yet.
 */
final class PostJournalEntry
{
    /** Journals an entry can be kept in: sales, purchases, bank, cash desk, miscellaneous. */
    public const array JOURNALS = ['VT', 'AC', 'BQ', 'CA', 'OD'];

    public const string DRAFT_PREFIX = 'DRAFT-';

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ReferenceNumbers $numbers,
        private readonly LegalEntities $entities,
        private readonly FiscalCalendar $calendar,
        private readonly EntityMonetaryEvidence $evidence,
        private readonly AcceptedOrders $orders,
        private readonly OrderInvoiceEvidence $invoiceEvidence,
    ) {}

    /**
     * @param  array{
     *     period_id?: int|null,
     *     legal_entity_id?: int|null,
     *     reference?: string|null,
     *     journal?: string|null,
     *     status?: string|null,
     *     transaction_date: string,
     *     description: string,
     *     currency: string,
     *     reversal_of_id?: int|null,
     *     kind?: string|null,
     *     lines: array<int, array{ledger_account_id: int, debit: string|float|int, credit: string|float|int, memo?: string|null, project_id?: int|null}>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data, ?JournalEntry $draft = null): JournalEntry
    {
        return $this->post($organization, $actor, $data, $draft, null);
    }

    /** Exact system receivable, not a generic actor-optional journal endpoint. */
    public function handleAutomaticReceivable(Organization $org, AutomaticCheckoutExecutionPermit $execution, int $invoiceId): JournalEntry
    {
        $execution->assertFor($org, $execution->order_id);
        $order = $this->orders->find($org->id, $execution->order_id);
        $income = OrderReceivablePolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $execution->seller_id)->whereKey($execution->incomePolicyId)->first();
        $link = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $execution->order_id)->where('invoice_id', $invoiceId)->where('automatic_execution_id', $execution->id)->first();
        $invoice = Invoice::query()->ofEntity($org->id, $execution->seller_id)->whereKey($invoiceId)->lockForUpdate()->first();
        if ($order === null || $income === null || $link === null || $invoice === null || $invoice->status !== 'issued' || $invoice->entry_id !== null
            || $invoice->allocations()->exists() || ! $this->invoiceEvidence->matches($order, $invoice, $link->binding)) {
            throw ValidationException::withMessages(['invoice' => __('The reviewed order receivable is not available for posting.')]);
        }
        $lines = [
            ['ledger_account_id' => $income->receivable_account_id, 'debit' => $order->total, 'credit' => '0'],
            ['ledger_account_id' => $income->revenue_account_id, 'debit' => '0', 'credit' => $order->net],
        ];
        if ($order->tax !== '0.0000') {
            if ($income->tax_account_id === null) {
                throw ValidationException::withMessages(['invoice' => __('The reviewed order receivable is not available for posting.')]);
            }
            $lines[] = ['ledger_account_id' => $income->tax_account_id, 'debit' => '0', 'credit' => $order->tax];
        }

        return $this->post($org, null, ['legal_entity_id' => $order->sellerId, 'journal' => 'VT', 'transaction_date' => $invoice->issued_on->toDateString(), 'currency' => $order->currency, 'description' => $invoice->reference, 'lines' => $lines], null, $execution);
    }

    /**
     * @param  array{period_id?:int|null,legal_entity_id?:int|null,reference?:string|null,journal?:string|null,status?:string|null,transaction_date:string,description:string,currency:string,reversal_of_id?:int|null,kind?:string|null,lines:array<int,array{ledger_account_id:int,debit:string|float|int,credit:string|float|int,memo?:string|null,project_id?:int|null}>}  $data
     */
    private function post(Organization $organization, ?Membership $actor, array $data, ?JournalEntry $draft, ?AutomaticCheckoutExecutionPermit $execution): JournalEntry
    {
        $asDraft = ($data['status'] ?? 'posted') === 'draft';
        if (($actor === null) !== ($execution !== null) || ($execution !== null && ($asDraft || $draft !== null || ($data['reversal_of_id'] ?? null) !== null || ($data['journal'] ?? null) !== 'VT'))) {
            throw ValidationException::withMessages(['entry' => __('The reviewed order receivable is not available for posting.')]);
        }
        if ($draft instanceof JournalEntry && ($draft->organization_id !== $organization->id || $draft->status !== 'draft')) {
            throw ValidationException::withMessages(['entry' => 'Only a draft entry can be changed.']);
        }

        $journal = Str::upper(trim((string) ($data['journal'] ?? 'OD')));
        if (! in_array($journal, self::JOURNALS, true)) {
            throw ValidationException::withMessages(['journal' => 'Choose a journal: sales, purchases, bank, cash or miscellaneous.']);
        }
        $currency = Str::upper(trim($data['currency']));
        $description = trim($data['description']);
        if ($description === '') {
            throw ValidationException::withMessages(['description' => 'Describe the entry in a few words.']);
        }

        $lines = $this->lines($data['lines'], $asDraft);
        $debits = '0.0000';
        $credits = '0.0000';
        foreach ($lines as $line) {
            $debits = Money::add($debits, $line['debit']);
            $credits = Money::add($credits, $line['credit']);
        }
        if (! $asDraft && Money::cmp($debits, $credits) !== 0) {
            throw ValidationException::withMessages(['lines' => 'Debits and credits must be equal. The difference is '.Money::words(Money::abs(Money::sub($debits, $credits)), $currency).'.']);
        }

        $txDate = Carbon::parse($data['transaction_date'])->toDateString();

        return DB::transaction(function () use ($organization, $actor, $data, $draft, $journal, $currency, $description, $lines, $txDate, $asDraft, $execution): JournalEntry {
            if (($data['reversal_of_id'] ?? null) !== null) {
                Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
                $original = JournalEntry::query()->where('organization_id', $organization->id)->whereKey($data['reversal_of_id'])->lockForUpdate()->firstOrFail();
                if ($original->legal_entity_id !== ($data['legal_entity_id'] ?? $original->legal_entity_id)
                    || VerifiedReceipt::query()->where('organization_id', $organization->id)->where('journal_entry_id', $original->id)->exists()) {
                    throw ValidationException::withMessages(['entry' => __('Review the verified receipt before reversing this entry.')]);
                }
                if ($original->provider_capture_posting_id !== null) {
                    throw ValidationException::withMessages(['entry' => __('Review the verified provider capture before reversing this entry.')]);
                }
                if (DB::table('order_refund_adjustments')->where('organization_id', $organization->id)->where('journal_entry_id', $original->id)->exists()) {
                    throw ValidationException::withMessages(['entry' => __('Review the verified returned funds before reversing this entry.')]);
                }
                if (DB::table('order_receivable_postings')->where('organization_id', $organization->id)->where('journal_entry_id', $original->id)->exists()) {
                    throw ValidationException::withMessages(['entry' => __('Review the posted order receivable before reversing this entry.')]);
                }
            }
            // Lock entity before the fiscal period/draft, then validate against
            // the currency observed after any concurrent settings change.
            $entity = $this->lockedEntity($organization, $data['legal_entity_id'] ?? $draft?->legal_entity_id);
            if ($currency !== $entity->currency) {
                throw ValidationException::withMessages(['currency' => 'This entry is in '.$currency.' but '.$entity->name.' keeps its books in '.$entity->currency.'.']);
            }
            if ($this->evidence->hasCurrencyMismatch($organization->id, $entity->id, $entity->currency)) {
                throw ValidationException::withMessages(['currency' => __('Existing financial records use another currency. Review this entity’s books before recording new amounts.')]);
            }
            $period = $this->period($organization, $entity, $data['period_id'] ?? null, $txDate);
            $this->checkAccounts($organization, $entity, $lines);

            $attributes = [
                'organization_id' => $organization->id,
                'legal_entity_id' => $entity->id,
                'period_id' => $period->id,
                'journal_code' => $journal,
                'transaction_date' => $txDate,
                'description' => $description,
                'currency' => $currency,
                'reversal_of_id' => $data['reversal_of_id'] ?? null,
                'kind' => $data['kind'] ?? null,
            ];
            if ($asDraft) {
                $attributes += ['status' => 'draft', 'reference' => $draft instanceof JournalEntry ? $draft->reference : self::DRAFT_PREFIX.Str::upper(Str::random(10))];
            } else {
                // The number is taken now, in this transaction: a posting that fails gives it back.
                $reference = isset($data['reference']) && trim($data['reference']) !== ''
                    ? Str::upper(trim($data['reference']))
                    : $this->numbers->next($organization->id, 'journal_entry', $txDate, $entity->id, $journal);
                $attributes += ['status' => 'posted', 'reference' => $reference, 'posted_by' => $actor?->id, 'automatic_execution_id' => $execution?->id, 'posted_at' => now()];
            }

            if ($draft instanceof JournalEntry) {
                $entry = JournalEntry::query()->where('organization_id', $organization->id)->whereKey($draft->id)->lockForUpdate()->firstOrFail();
                if ($entry->status !== 'draft') {
                    throw ValidationException::withMessages(['entry' => 'This draft was already posted or discarded.']);
                }
                $entry->forceFill($attributes)->save();
                JournalLine::query()->where('organization_id', $organization->id)->where('entry_id', $entry->id)->delete();
            } else {
                $entry = JournalEntry::create($attributes);
            }

            foreach ($lines as $line) {
                JournalLine::create([
                    'organization_id' => $organization->id,
                    'entry_id' => $entry->id,
                    'ledger_account_id' => $line['ledger_account_id'],
                    'project_id' => $line['project_id'],
                    'unit_id' => null,
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'],
                ]);
            }

            $this->audit->record($organization, $actor, $asDraft ? 'finance.journal.drafted' : 'finance.journal.posted', 'journal_entry', $entry->id, [
                'reference' => $entry->reference,
                'journal' => $journal,
                'period_id' => $period->id,
            ]);

            return $entry;
        });
    }

    private function lockedEntity(Organization $organization, ?int $entityId): LegalEntitySummary
    {
        $entity = $this->entities->lock($organization->id, $entityId);
        if (! $entity instanceof LegalEntitySummary) {
            throw ValidationException::withMessages(['entity' => 'Choose the legal entity this entry belongs to.']);
        }

        return $entity;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<array{ledger_account_id: int, debit: string, credit: string, memo: string|null, project_id: int|null}>
     */
    private function lines(array $lines, bool $asDraft): array
    {
        if (count($lines) < ($asDraft ? 1 : 2)) {
            throw ValidationException::withMessages(['lines' => $asDraft ? 'Add at least one line.' : 'A journal entry needs at least two lines.']);
        }

        $clean = [];
        foreach ($lines as $line) {
            try {
                $debit = Money::of($line['debit'] ?? 0);
                $credit = Money::of($line['credit'] ?? 0);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['lines' => 'Amounts must be numbers.']);
            }
            if (! (Money::isPositive($debit) xor Money::isPositive($credit)) || Money::cmp($debit, '0') < 0 || Money::cmp($credit, '0') < 0) {
                throw ValidationException::withMessages(['lines' => 'Each line needs an amount in either the debit or the credit column, not both and not neither.']);
            }
            $memo = isset($line['memo']) ? trim((string) $line['memo']) : '';
            $clean[] = [
                'ledger_account_id' => (int) $line['ledger_account_id'],
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $memo !== '' ? mb_substr($memo, 0, 255) : null,
                'project_id' => isset($line['project_id']) ? (int) $line['project_id'] : null,
            ];
        }

        return $clean;
    }

    private function period(Organization $organization, LegalEntitySummary $entity, ?int $periodId, string $date): FiscalPeriod
    {
        if ($periodId === null) {
            $period = $this->calendar->periodFor($organization->id, $entity->id, $date, $entity->fiscalYearStartMonth);
            $period = FiscalPeriod::query()->where('organization_id', $organization->id)->whereKey($period->id)->lockForUpdate()->firstOrFail();
        } else {
            $period = FiscalPeriod::query()->where('organization_id', $organization->id)->where('legal_entity_id', $entity->id)->whereKey($periodId)->lockForUpdate()->first();
        }
        if (! $period instanceof FiscalPeriod) {
            throw ValidationException::withMessages(['period_id' => 'This fiscal period does not belong to this legal entity.']);
        }
        if ($period->status !== 'open') {
            throw ValidationException::withMessages(['period_id' => 'Cannot post to a closed fiscal period.']);
        }
        if ($date < $period->starts->toDateString() || $date > $period->ends->toDateString()) {
            throw ValidationException::withMessages(['transaction_date' => 'Transaction date is outside the selected fiscal period.']);
        }

        return $period;
    }

    /** @param  list<array{ledger_account_id: int, debit: string, credit: string, memo: string|null, project_id: int|null}>  $lines */
    private function checkAccounts(Organization $organization, LegalEntitySummary $entity, array $lines): void
    {
        $ids = array_values(array_unique(array_map(static fn (array $l): int => $l['ledger_account_id'], $lines)));
        $accounts = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->whereIn('id', $ids)->get()->keyBy('id');
        if ($accounts->count() !== count($ids)) {
            throw ValidationException::withMessages(['lines' => 'Every account must belong to the same legal entity as the entry.']);
        }
        foreach ($accounts as $account) {
            if (! $account->postable) {
                $child = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->where('parent_id', $account->id)->where('postable', true)->where('active', true)->orderBy('code')->first();
                throw ValidationException::withMessages(['lines' => 'Choose a detailed account. '.$account->code.' · '.($account->display_name ?? $account->name).' is a heading; '
                    .($child instanceof LedgerAccount ? 'post to '.$child->code.' or one of its sub-accounts.' : 'post to one of its sub-accounts.')]);
            }
            if (! $account->active) {
                throw ValidationException::withMessages(['lines' => 'The account '.$account->code.' · '.($account->display_name ?? $account->name).' is deactivated. Choose another account.']);
            }
        }
    }
}
