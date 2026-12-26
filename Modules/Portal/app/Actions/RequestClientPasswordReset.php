<?php

namespace Modules\Portal\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Jobs\SendClientPasswordReset;
use Modules\Portal\Services\ClientSecurityAuthority;

final readonly class RequestClientPasswordReset
{
    public function __construct(private ClientSecurityAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $client, string $reason): void
    {
        abort_unless(Auth::id() === $actor->user_id, 403);
        DB::transaction(function () use ($organization, $actor, $client, $reason): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $this->authority->lockActor($organization, $actor);
            abort_unless($this->authority->associated($organization, $client), 404);
            abort_unless($this->authority->external($organization, $actor, $client), 403);
            if (User::query()->whereKey($client)->whereNotNull('email_verified_at')->sharedLock()->first(['id']) === null) {
                throw ValidationException::withMessages(['reason' => __('Choose a client account with a verified email.')]);
            }
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            $this->audit->record($organization, $actor, 'client.password_reset_requested', 'client_account', $client, ['reason' => $reason]);
            Bus::dispatch((new SendClientPasswordReset($organization->id, $actor->id, $client))->onQueue('mail')->afterCommit());
        }, 3);
    }
}
