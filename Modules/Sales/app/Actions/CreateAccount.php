<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;

final class CreateAccount
{
    public function __construct(private readonly AuditTrail $audit, private readonly AccessControl $access) {}

    /**
     * @param  array{
     *     name: string,
     *     kind: string,
     *     status: string,
     *     website: string|null,
     *     country: string|null,
     *     owner_id: int|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Account
    {
        $ownerId = $data['owner_id'];
        if ($ownerId !== null) {
            $exists = Membership::query()
                ->where('organization_id', $organization->id)
                ->whereKey($ownerId)
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages([
                    'owner_id' => 'Selected owner must belong to this organisation.',
                ]);
            }
        }

        $website = $data['website'] !== null && trim($data['website']) !== '' ? trim($data['website']) : null;
        $country = $data['country'] !== null && trim($data['country']) !== '' ? Str::upper(trim($data['country'])) : null;

        return DB::transaction(function () use ($organization, $actor, $data, $website, $country, $ownerId): Account {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.accounts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.accounts.create');

            $account = Account::create([
                'organization_id' => $organization->id,
                'name' => trim($data['name']),
                'kind' => trim($data['kind']),
                'status' => trim($data['status']),
                'website' => $website,
                'country' => $country,
                'owner_id' => $ownerId,
            ]);

            $this->audit->record(
                $organization,
                $actor,
                'sales.account.created',
                'account',
                $account->id,
                ['name' => $account->name, 'kind' => $account->kind],
            );

            return $account;
        });
    }
}
