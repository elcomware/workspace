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

    /** @param array{content: array<string, mixed>, output_id: int|null, status: string|null, title?: string, kind?: string} $data */
    public function handle(Organization $organization, Membership $actor, Document $document, array $data, ?int $baseRevision = null): DocumentVersion
    {
        if ($document->organization_id !== $organization->id) {
            abort(404);
        }

        if ($data['output_id'] !== null && ! app(MediaAssets::class)->exists($organization->id, (int) $data['output_id'])) {
            throw ValidationException::withMessages(['output_id' => 'Selected output asset does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $document, $data, $baseRevision): DocumentVersion {
            // Lock the stable parent row before reading its revisions. PostgreSQL
            // cannot apply FOR UPDATE to a MAX() query, and locking an empty
            // child set would not serialize the first revision.
            Document::query()
                ->where('organization_id', $organization->id)
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail(['id']);

            $maxRev = DocumentVersion::query()
                ->where('organization_id', $organization->id)
                ->where('document_id', $document->id)
                ->max('revision');

            $currentRevision = is_numeric($maxRev) ? (int) $maxRev : 0;
            if ($baseRevision !== null && $currentRevision !== $baseRevision) {
                throw ValidationException::withMessages(['revision' => __('A newer version exists. Reopen it from the library or save a copy.')]);
            }
            $revision = $currentRevision + 1;

            $version = DocumentVersion::create([
                'organization_id' => $organization->id,
                'document_id' => $document->id,
                'revision' => $revision,
                'editor_id' => $actor->id,
                'content' => $data['content'],
                'output_id' => $data['output_id'],
                'approval_id' => null,
            ]);

            $documentFields = array_intersect_key($data, ['title' => true, 'kind' => true]);
            if ($data['status'] !== null && in_array($data['status'], ['draft', 'review', 'final', 'archived'], true)) {
                $documentFields['status'] = $data['status'];
            }
            if ($documentFields !== []) {
                $document->forceFill($documentFields)->save();
            }

            $this->audit->record($organization, $actor, 'documents.version.saved', 'document_version', $version->id, [
                'document_id' => $document->id,
                'revision' => $revision,
            ]);

            return $version;
        });
    }
}
