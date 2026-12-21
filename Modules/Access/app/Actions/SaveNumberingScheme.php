<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Numbering\NumberingSchemes;
use Illuminate\Support\Facades\DB;

/** Changes the pattern of one record type, for the whole organisation or for one legal entity. */
final class SaveNumberingScheme
{
    public function __construct(
        private readonly NumberingSchemes $schemes,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, string $documentType, ?int $legalEntityId, string $pattern, string $reset, int $startAt): void
    {
        DB::transaction(function () use ($organization, $actor, $documentType, $legalEntityId, $pattern, $reset, $startAt): void {
            $this->schemes->save($organization->id, $documentType, $legalEntityId, $pattern, $reset, $startAt);

            $this->audit->record($organization, $actor, 'numbering.scheme.saved', 'numbering_scheme', null, [
                'document_type' => $documentType,
                'legal_entity_id' => $legalEntityId,
                'pattern' => trim($pattern),
                'reset' => $reset,
                'start_at' => $startAt,
            ]);
        });
    }
}
