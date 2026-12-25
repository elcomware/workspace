<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\ReviewedEntitlementWindow;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use Modules\Portal\Services\Commerce\Lifecycle\EntitlementWindow;

/** Resolved server facts within one caller transaction, never browser data. */
final readonly class EntitlementIssueFacts
{
    public function __construct(
        public AcceptedDigitalOrderSnapshot $accepted,
        public VerifiedOrderSettlementSnapshot $settlement,
        public ReviewedEntitlementWindow $policy,
        public EntitlementWindow $window,
        public FulfilmentKind $fulfilment,
    ) {}

    /** @return array<string,mixed> */
    public function delivery(): array
    {
        $release = $this->accepted->release;
        $capability = $this->accepted->capability;

        return [
            'release' => $release === null ? null : get_object_vars($release),
            'capability' => $capability === null ? null : [...get_object_vars($capability), 'kind' => $capability->kind->value],
            'durationDays' => $this->accepted->durationDays, 'outputFormat' => $this->accepted->outputFormat, 'generationQuota' => $this->accepted->generationQuota,
        ];
    }
}
