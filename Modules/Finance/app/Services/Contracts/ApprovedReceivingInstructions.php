<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\ReceivingInstructions;
use App\Contracts\Finance\ReceivingInstructionSnapshot;
use App\Contracts\Finance\ReceivingMethod;
use Modules\Finance\Models\ReceivingInstructionVersion;
use Modules\Finance\Services\ReceivingInstructionEvidence;

final class ApprovedReceivingInstructions implements ReceivingInstructions
{
    public function __construct(private readonly LegalEntities $entities, private readonly Approvals $approvals, private readonly ReceivingInstructionEvidence $evidence) {}

    public function find(int $organizationId, int $sellerId, string $currency, string $region, ReceivingMethod $method, string $on): ?ReceivingInstructionSnapshot
    {
        if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $on) || ! checkdate((int) substr($on, 5, 2), (int) substr($on, 8, 2), (int) substr($on, 0, 4))) {
            return null;
        }
        $entity = $this->entities->find($organizationId, $sellerId);
        if ($entity === null || $entity->status !== 'active' || $entity->currency !== $currency || ! preg_match('/^[A-Z]{2}$/D', $region)) {
            return null;
        }
        $rows = ReceivingInstructionVersion::query()->where('organization_id', $organizationId)->where('legal_entity_id', $sellerId)
            ->where('currency', $currency)->where('region', $region)->where('method', $method->value)->where('status', 'approved')->whereNull('revoked_at')
            ->where('effective_from', '<=', $on)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $on))->limit(2)->get();
        $version = $rows->first();
        if ($rows->count() !== 1 || $version === null || $version->approval_id === null || $version->binding === null || $version->decided_at === null
            || $version->decided_at->toDateString() > $on || ! hash_equals($version->binding, ReceivingInstructionEvidence::binding($version))
            || ! $this->evidence->matches($version, $entity)) {
            return null;
        }
        $approval = $this->approvals->configurationState($organizationId, $version->approval_id, $version->binding);
        if ($approval === null || $approval['status'] !== 'approved' || $approval['requesterId'] !== $version->author_id || $approval['reviewerId'] !== $version->reviewer_id) {
            return null;
        }

        return new ReceivingInstructionSnapshot($version->id, $organizationId, $sellerId, $version->bank_account_id, $version->version, $version->method, $version->region, $version->currency, $version->payee, $version->institution, $version->masked_destination, $version->effective_from->toDateString(), $version->effective_to?->toDateString());
    }
}
