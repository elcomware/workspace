<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Documents\Models\Document;

final class ArchiveDocuments
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Archive documents, or return archived ones to drafts.
     *
     * @param  list<int>  $ids
     * @param  callable(Document): bool  $mayEdit
     */
    public function handle(Organization $organization, Membership $actor, array $ids, bool $archive, callable $mayEdit): int
    {
        $changed = 0;
        $documents = Document::query()->where('organization_id', $organization->id)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        abort_unless($documents->count() === count(array_unique($ids)), 404);
        foreach ($documents as $document) {
            abort_unless($mayEdit($document), 403);
        }
        foreach ($documents as $document) {
            $document->forceFill(['status' => $archive ? 'archived' : 'draft'])->save();
            $this->audit->record($organization, $actor, $archive ? 'documents.document.archived' : 'documents.document.reopened', 'document', $document->id);
            $changed++;
        }

        return $changed;
    }
}
