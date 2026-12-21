<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Numbering\NumberingSchemes;
use Illuminate\Support\Facades\DB;

/** Puts the ready-made pattern back for a record type, or drops a legal entity's own pattern. */
final class RestoreNumberingDefault
{
    public function __construct(
        private readonly NumberingSchemes $schemes,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, string $documentType, ?int $legalEntityId): void
    {
        DB::transaction(function () use ($organization, $actor, $documentType, $legalEntityId): void {
            $this->schemes->restoreDefault($organization->id, $documentType, $legalEntityId);

            $this->audit->record($organization, $actor, 'numbering.scheme.restored', 'numbering_scheme', null, [
                'document_type' => $documentType,
                'legal_entity_id' => $legalEntityId,
            ]);
        });
    }
}
