<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

/**
 * Client accounts and proposals as correspondence sources: who to write to,
 * what they asked for, and what was quoted. The document studio fills letter
 * and proposal fields from them.
 * Account existence and names: {@see ClientAccounts}.
 * Implemented by the Sales module.
 */
#[Bind(NullClientCorrespondence::class)]
interface ClientCorrespondence
{
    /** @return list<CorrespondentClient> Client accounts sorted by name. */
    public function clients(int $organizationId): array;

    /** @return list<ProposalLetter> Latest revision of each proposal, newest first. */
    public function proposals(int $organizationId): array;
}
