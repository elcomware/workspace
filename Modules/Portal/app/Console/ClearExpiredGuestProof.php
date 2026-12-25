<?php

namespace Modules\Portal\Console;

use Illuminate\Console\Command;
use Modules\Portal\Services\CommerceGuestChallenges;

final class ClearExpiredGuestProof extends Command
{
    protected $signature = 'workspace:clear-expired-guest-proof';

    protected $description = 'Clear expired transient commerce mailbox-proof secrets without deleting history';

    public function handle(CommerceGuestChallenges $proofs): int
    {
        $this->info('Cleared '.$proofs->clearExpiredSensitive().' expired guest proof secrets.');

        return self::SUCCESS;
    }
}
