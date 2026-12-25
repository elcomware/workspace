<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\ReceivingInstructionVersion;

/** Identifies an existing, unambiguous, entity-scoped incoming statement mapping. */
final class ReceivingInstructionEvidence
{
    public function bank(int $organizationId, LegalEntitySummary $entity, int $bankId, bool $lock = false): ?BankAccount
    {
        if ($entity->status !== 'active') {
            return null;
        }
        $bank = BankAccount::query()->ofEntity($organizationId, $entity->id)->whereKey($bankId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if ($bank === null || $bank->currency !== $entity->currency || self::suffix($bank->masked_number) === null) {
            return null;
        }
        $ledger = LedgerAccount::query()->ofEntity($organizationId, $entity->id)->whereKey($bank->ledger_account_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if ($ledger === null || ! $ledger->active || ! $ledger->postable || $ledger->category !== 'asset' || $ledger->normal_side !== 'debit'
            || ! in_array($ledger->role, [null, 'cash', 'petty_cash'], true)
            || BankAccount::query()->ofEntity($organizationId, $entity->id)->where('ledger_account_id', $ledger->id)->limit(2)->count() !== 1) {
            return null;
        }

        return $bank;
    }

    public function matches(ReceivingInstructionVersion $version, LegalEntitySummary $entity, bool $lock = false): bool
    {
        $bank = $this->bank($version->organization_id, $entity, $version->bank_account_id, $lock);

        return $bank !== null && $bank->ledger_account_id === $version->ledger_account_id
            && $version->currency === $entity->currency && self::mask(self::suffix($bank->masked_number) ?? '') === $version->masked_destination;
    }

    public static function suffix(string $value): ?string
    {
        return preg_match('/([A-Z0-9]{4})$/iD', trim($value), $matches) === 1 ? strtoupper($matches[1]) : null;
    }

    public static function mask(string $suffix): string
    {
        return '•••• '.$suffix;
    }

    public static function binding(ReceivingInstructionVersion $version): string
    {
        // Bind actual encrypted bytes, not a low-entropy hash of a raw destination.
        return hash('sha256', json_encode([
            'receiving_instruction_v1', $version->id, $version->organization_id, $version->legal_entity_id, $version->bank_account_id,
            $version->ledger_account_id, $version->version, $version->method->value, $version->region, $version->currency,
            $version->payee, $version->institution, $version->getRawOriginal('destination'), $version->getRawOriginal('routing'),
            $version->masked_destination, $version->effective_from->toDateString(), $version->effective_to?->toDateString(),
            $version->author_id, $version->reviewer_id,
        ], JSON_THROW_ON_ERROR));
    }
}
