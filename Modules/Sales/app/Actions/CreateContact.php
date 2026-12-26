<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;

final class CreateContact
{
    public function __construct(private readonly AuditTrail $audit, private readonly AccessControl $access) {}

    /**
     * @param  array{
     *     account_id: int,
     *     name: string,
     *     email: string|null,
     *     phone: string|null,
     *     job_title: string|null,
     *     consented: bool,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Contact
    {
        $account = Account::query()
            ->where('organization_id', $organization->id)
            ->whereKey($data['account_id'])
            ->first();

        if (! $account instanceof Account) {
            throw ValidationException::withMessages([
                'account_id' => 'Selected account must belong to this organisation.',
            ]);
        }

        $email = $data['email'] !== null && trim($data['email']) !== '' ? strtolower(trim($data['email'])) : null;
        $phone = $data['phone'] !== null && trim($data['phone']) !== '' ? trim($data['phone']) : null;
        $jobTitle = $data['job_title'] !== null && trim($data['job_title']) !== '' ? trim($data['job_title']) : null;

        return DB::transaction(function () use ($organization, $actor, $account, $data, $email, $phone, $jobTitle): Contact {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.contacts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.accounts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.contacts.create');

            $contact = Contact::create([
                'organization_id' => $organization->id,
                'account_id' => $account->id,
                'name' => trim($data['name']),
                'email' => $email,
                'phone' => $phone,
                'job_title' => $jobTitle,
                'consent_at' => $data['consented'] ? now() : null,
            ]);

            $this->audit->record(
                $organization,
                $actor,
                'sales.contact.created',
                'contact',
                $contact->id,
                ['account_id' => $account->id, 'name' => $contact->name],
            );

            return $contact;
        });
    }
}
