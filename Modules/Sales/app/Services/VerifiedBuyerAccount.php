<?php

namespace Modules\Sales\Services;

use App\Models\Organization;
use App\Models\User;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\SalesCommerceBuyer;

/** Dedicated verified buyer association; never attach to a CRM contact by guessed email. */
final class VerifiedBuyerAccount
{
    public function resolve(Organization $organization, User $buyer): ?SalesCommerceBuyer
    {
        $association = SalesCommerceBuyer::query()->where('organization_id', $organization->id)->where('user_id', $buyer->id)->lockForUpdate()->first();
        if ($association !== null) {
            $account = Account::query()->where('organization_id', $organization->id)->lockForUpdate()->find($association->account_id);
            $contact = Contact::query()->where('organization_id', $organization->id)->where('account_id', $association->account_id)->lockForUpdate()->find($association->contact_id);
            if ($account === null || $account->status !== 'active' || $account->kind !== 'client' || $contact === null) {
                return null;
            }
            if ($contact->email !== $buyer->email) {
                $contact->forceFill(['email' => $buyer->email])->save();
            }

            return $association;
        }

        // Never find or link existing CRM contact by email. Current verified consent starts a dedicated association.
        $name = trim($buyer->name);
        if ($name === '') {
            return null;
        }
        $account = Account::query()->create(['organization_id' => $organization->id, 'name' => mb_substr($name, 0, 180), 'kind' => 'client', 'status' => 'active']);
        $contact = Contact::query()->create(['organization_id' => $organization->id, 'account_id' => $account->id, 'name' => mb_substr($name, 0, 160), 'email' => $buyer->email]);

        return SalesCommerceBuyer::query()->create(['organization_id' => $organization->id, 'user_id' => $buyer->id, 'account_id' => $account->id, 'contact_id' => $contact->id]);
    }
}
