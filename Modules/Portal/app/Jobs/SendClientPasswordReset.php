<?php

namespace Modules\Portal\Jobs;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Modules\Portal\Services\ClientSecurityAuthority;

final class SendClientPasswordReset implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 75;

    public function __construct(private readonly int $organizationId, private readonly int $actorId, private readonly int $clientId) {}

    public function handle(ClientSecurityAuthority $authority, AuditTrail $audit): void
    {
        DB::transaction(function () use ($authority, $audit): void {
            $organization = Organization::query()->whereKey($this->organizationId)->lockForUpdate()->first();
            $actor = Membership::query()->where('organization_id', $this->organizationId)->whereKey($this->actorId)->first();
            if ($organization === null || $actor === null) {
                return;
            }
            try {
                $authority->lockActor($organization, $actor);
            } catch (AuthorizationException) {
                return;
            }
            $recipient = $authority->verifiedRecipient($organization, $actor, $this->clientId);
            if ($recipient === null) {
                return;
            }
            // The recipient alone receives a normal broker-controlled reset link.
            if (Password::broker()->sendResetLink(['email' => $recipient->email]) === Password::RESET_LINK_SENT) {
                $audit->record($organization, $actor, 'client.password_reset_sent', 'client_account', $this->clientId);
            }
        });
    }
}
