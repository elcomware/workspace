<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\LedgerChart;
use Modules\Finance\Services\Money;

/**
 * Posts one finance-desk journal entry of a known type (debit and credit lines
 * come from the chart), or the reversal of an earlier one.
 */
final class PostTypedJournalEntry
{
    public function __construct(
        private readonly PostJournalEntry $post,
        private readonly LegalEntities $entities,
    ) {}

    /**
     * The journal an entry belongs to, which starts its number: AC purchases (supplier bills),
     * BQ bank and cash movements, OD everything else.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string}  $type
     */
    private static function journalCode(array $type): string
    {
        $suppliers = ['vendor', 'equipmentVendor'];
        if (in_array($type[2], $suppliers, true)) {
            return 'AC';
        }

        return in_array($type[1], [...$suppliers, 'cash'], true) || $type[2] === 'cash' ? 'BQ' : 'OD';
    }

    /** @param  array{kind: string, date: string, amount: float|int|string, memo: string, project_id?: int|null, reverses?: int|null, legal_entity_id?: int|null}  $data */
    public function handle(Organization $organization, Membership $actor, array $data): JournalEntry
    {
        $entity = $this->entities->find($organization->id, $data['legal_entity_id'] ?? 0) ?? $this->entities->primary($organization->id);
        if ($entity === null) {
            throw ValidationException::withMessages(['entity' => 'Choose the legal entity this entry belongs to.']);
        }

        $original = null;
        if (! empty($data['reverses'])) {
            $original = JournalEntry::query()->ofEntity($organization->id, $entity->id)->whereKey($data['reverses'])->with('lines')->first();
            if ($original === null || $original->reversal_of_id !== null || JournalEntry::query()->where('organization_id', $organization->id)->where('reversal_of_id', $original->id)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This entry cannot be reversed.']);
            }
            if ($data['date'] < $original->transaction_date->toDateString()) {
                throw ValidationException::withMessages(['date' => 'A reversal cannot predate the original entry.']);
            }
        }
        $type = LedgerChart::journalType(($original !== null && $original->kind !== null) ? $original->kind : $data['kind']);
        if ($type === null) {
            throw ValidationException::withMessages(['kind' => 'Choose a transaction type.']);
        }
        [, $debit, $credit] = $type;
        if ($original !== null) {
            [$debit, $credit] = [$credit, $debit];
        }
        $project = $original !== null ? $original->lines->first()?->project_id : ($data['project_id'] ?? null);
        if (($type[1] === 'direct') !== ($project !== null)) {
            throw ValidationException::withMessages(['project' => 'Choose a project for project costs only.']);
        }
        $amount = Money::of($data['amount']);
        if ($original !== null) {
            $amount = '0.0000';
            foreach ($original->lines as $line) {
                $amount = Money::add($amount, Money::of($line->debit));
            }
        }

        return $this->post->handle($organization, $actor, [
            'legal_entity_id' => $entity->id,
            'journal' => self::journalCode($type),
            'transaction_date' => $data['date'],
            'description' => $data['memo'],
            'currency' => $entity->currency,
            'reversal_of_id' => $original?->id,
            'kind' => $type[0],
            'lines' => [
                ['ledger_account_id' => LedgerChart::account($organization->id, $debit, $entity->id)->id, 'debit' => $amount, 'credit' => 0, 'project_id' => $project],
                ['ledger_account_id' => LedgerChart::account($organization->id, $credit, $entity->id)->id, 'debit' => 0, 'credit' => $amount, 'project_id' => $project],
            ],
        ]);
    }
}
