<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;

final class SaveDocumentVersion
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{content: array<string, mixed>, output_id: int|null, status: string|null} $data */
    public function handle(Organization $organization, Membership $actor, Document $document, array $data): DocumentVersion
    {
        if ($document->organization_id !== $organization->id) {
            abort(404);
        }

        if ($data['output_id'] !== null && ! app(MediaAssets::class)->exists($organization->id, (int) $data['output_id'])) {
            throw ValidationException::withMessages(['output_id' => 'Selected output asset does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $document, $data): DocumentVersion {
            $maxRev = DocumentVersion::query()
                ->where('organization_id', $organization->id)
                ->where('document_id', $document->id)
                ->lockForUpdate()
                ->max('revision');

            $revision = (is_numeric($maxRev) ? (int) $maxRev : 0) + 1;

            $version = DocumentVersion::create([
                'organization_id' => $organization->id,
                'document_id' => $document->id,
                'revision' => $revision,
                'editor_id' => $actor->id,
                'content' => $data['content'],
                'output_id' => $data['output_id'],
                'approval_id' => null,
            ]);

            if ($data['status'] !== null && in_array($data['status'], ['draft', 'review', 'final', 'archived'], true)) {
                $document->forceFill(['status' => $data['status']])->save();
            }

            $this->audit->record($organization, $actor, 'documents.version.saved', 'document_version', $version->id, [
                'document_id' => $document->id,
                'revision' => $revision,
            ]);

            return $version;
        });
    }
}
