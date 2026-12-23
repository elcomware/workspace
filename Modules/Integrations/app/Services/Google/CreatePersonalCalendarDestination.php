<?php

namespace Modules\Integrations\Services\Google;

use App\Models\Organization;
use App\Models\User;

/** One irreversible claim and a single provider mutation, outside all DB locks. */
final class CreatePersonalCalendarDestination
{
    public function __construct(private readonly PersonalCalendarActivation $activation, private readonly PersonalCalendarProvisioning $provisions, private readonly PersonalGoogleCalendarTransport $transport) {}

    public function create(Organization $organization, User $actor, int $generation, int $id): void
    {
        $this->activation->requireEnabled();
        $capability = $this->provisions->begin($organization, $actor, $generation, $id, true);
        $this->activation->requireEnabled();
        $authorization = $this->provisions->authorizeCreateDispatch($organization, $actor, $generation, $id, $capability);
        $receipt = $this->transport->createSecondary($authorization->access(), $authorization->binding(),
            function () use ($organization, $actor, $generation, $id, $capability, $authorization): void {
                $this->activation->requireEnabled();
                $this->provisions->assertCurrentCreateDispatch($organization, $actor, $generation, $id, $capability, $authorization);
            });
        // Already-attempted verified receipts may be recorded locally; revoked membership/consent/binding still refuses.
        $this->provisions->finish($organization, $actor, $generation, $id, $capability, $receipt);
    }
}
