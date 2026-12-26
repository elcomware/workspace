<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\ClientContact;
use App\Contracts\Sales\ClientContacts;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Contract;

/** Sales' implementation of the core client contact directory. */
final class SalesClientContacts implements ClientContacts
{
    public function contacts(int $organizationId): array
    {
        $contacts = [];
        foreach (Contact::query()->where('organization_id', $organizationId)->orderBy('name')->get() as $contact) {
            $contacts[] = self::dto($contact);
        }

        return $contacts;
    }

    public function invitationChoices(int $organizationId, int $accountId, string $search): array
    {
        $contacts = Contact::query()->where('organization_id', $organizationId)->where('account_id', $accountId)
            ->whereNotNull('email')->where('email', '!=', '')
            ->where(fn ($query) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->limit(25)->get();

        return array_values($contacts->map(self::dto(...))->all());
    }

    public function find(int $organizationId, int $contactId): ?ClientContact
    {
        $contact = Contact::query()->where('organization_id', $organizationId)->whereKey($contactId)->first();

        return $contact instanceof Contact ? self::dto($contact) : null;
    }

    public function lock(int $organizationId, int $contactId): ?ClientContact
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Contact witness needs an active transaction.');
        }
        $contact = Contact::query()->where('organization_id', $organizationId)->whereKey($contactId)->sharedLock()->first();

        return $contact instanceof Contact ? self::dto($contact) : null;
    }

    public function accountIdsForContacts(int $organizationId, array $contactIds): array
    {
        return $contactIds === [] ? [] : Contact::query()->where('organization_id', $organizationId)
            ->whereIntegerInRaw('id', $contactIds)->pluck('account_id', 'id')->all();
    }

    public function accountContactIdQuery(int $organizationId, int $accountId): Builder
    {
        return Contact::query()->where('organization_id', $organizationId)->where('account_id', $accountId)
            ->select('id as contact_id')->toBase();
    }

    public function contractReferences(int $organizationId): array
    {
        $references = [];
        foreach (Contract::query()->where('organization_id', $organizationId)->orderBy('reference')->get(['id', 'reference']) as $contract) {
            $references[$contract->id] = $contract->reference;
        }

        return $references;
    }

    public function contractBelongsToAccount(int $organizationId, int $contractId, int $accountId): bool
    {
        return Contract::query()
            ->where('organization_id', $organizationId)
            ->where('account_id', $accountId)
            ->whereKey($contractId)
            ->exists();
    }

    private static function dto(Contact $contact): ClientContact
    {
        return new ClientContact($contact->id, $contact->account_id, $contact->name, $contact->email);
    }
}
