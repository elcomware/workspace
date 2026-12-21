<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\Approvals;
use App\Contracts\Media\MediaSelections;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;

/**
 * Saves a document studio draft: the first save creates the document, later
 * saves add a version. "Mark ready" moves the document to review and opens an
 * approval request for the saved version.
 */
final class SaveStudioDraft
{
    public function __construct(
        private readonly CreateDocument $create,
        private readonly SaveDocumentVersion $version,
        private readonly Approvals $approvals,
    ) {}

    /**
     * @param  array<string, mixed>  $draft  the complete draft (kind, title, body, recipient, brand…)
     */
    public function handle(Organization $organization, Membership $actor, ?Document $document, array $draft, bool $ready, ?int $baseRevision = null): DocumentVersion
    {
        $title = trim(is_string($draft['title'] ?? null) ? $draft['title'] : '');
        $kind = trim(is_string($draft['kind'] ?? null) ? $draft['kind'] : 'Letter');
        $status = $ready ? 'review' : 'draft';

        return DB::transaction(function () use ($organization, $actor, $document, $draft, $ready, $baseRevision, $title, $kind, $status): DocumentVersion {
            $media = app(MediaSelections::class);
            $refs = [];
            if (! empty($draft['brand']['logoMedia']['id'])) {
                $logo = $media->resolve($actor, 'brand', (int) $draft['brand']['logoMedia']['id']);
                $draft['brand']['logoMedia'] = $logo;
                $draft['brand']['logo'] = $logo['url'];
                $refs['logo'] = $logo['version_id'];
            }
            $space = app(MediaSpaces::class)->documentSpace($organization->id, $document?->project_id);
            foreach ($draft['attachments'] ?? [] as $i => $file) {
                $pick = $media->resolve($actor, $space, (int) $file['id'], false);
                $draft['attachments'][$i] = $pick;
                $refs['attachment-'.($i + 1)] = $pick['version_id'];
            }
            if ($document === null) {
                $document = $this->create->handle($organization, $actor, [
                    'template_id' => null,
                    'project_id' => null,
                    'account_id' => null,
                    'kind' => $kind,
                    'title' => $title,
                    'content' => $draft,
                ]);
                $version = DocumentVersion::query()
                    ->where('organization_id', $organization->id)
                    ->where('document_id', $document->id)
                    ->orderByDesc('revision')
                    ->firstOrFail();
                $document->forceFill(['status' => $status])->save();
            } else {
                $latest = DocumentVersion::query()
                    ->where('organization_id', $organization->id)
                    ->where('document_id', $document->id)
                    ->max('revision');
                if ($baseRevision !== null && is_numeric($latest) && (int) $latest !== $baseRevision) {
                    throw ValidationException::withMessages(['revision' => 'A newer version exists. Reopen it from the library or save a copy.']);
                }
                $document->forceFill(['title' => $title, 'kind' => $kind])->save();
                $version = $this->version->handle($organization, $actor, $document, [
                    'content' => $draft,
                    'output_id' => null,
                    'status' => $status,
                ]);
            }

            $media->sync($actor, 'document_version', $version->id, 'studio', $refs);
            if ($ready) {
                $approval = $this->approvals->open($organization, $actor, 'Document ready for review: '.$title);
                if ($approval > 0) {
                    $version->forceFill(['approval_id' => $approval])->save();
                }
            }

            return $version;
        });
    }
}
