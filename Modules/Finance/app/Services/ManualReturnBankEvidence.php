<?php

namespace Modules\Finance\Services;

/** Internal exact independently matched outgoing bank and compensating journal witness. */
final readonly class ManualReturnBankEvidence
{
    public function __construct(public int $bankId, public int $transactionId, public int $matchId, public int $entryId, public int $bankLineId, public int $receivableLineId, public int $postedBy, public int $matchedBy, public string $bookedOn, #[\SensitiveParameter] public string $reference, public string $binding) {}
}
