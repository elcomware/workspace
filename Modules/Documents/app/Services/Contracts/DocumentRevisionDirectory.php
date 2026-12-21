<?php

namespace Modules\Documents\Services\Contracts;

use App\Contracts\Documents\DocumentRevision;
use App\Contracts\Documents\DocumentRevisions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Documents' implementation of the core document-revision lookup. */
final class DocumentRevisionDirectory implements DocumentRevisions
{
    public function recent(int $organizationId, int $limit = 50): array
    {
        $rows = $this->query($organizationId)->orderByDesc('document_versions.id')->limit($limit)->get();

        $out = [];
        foreach ($rows as $row) {
            $out[] = $this->map($row);
        }

        return $out;
    }

    public function find(int $organizationId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach ($this->query($organizationId)->whereIn('document_versions.id', $ids)->get() as $row) {
            $revision = $this->map($row);
            $out[$revision->id] = $revision;
        }

        return $out;
    }

    public function exists(int $organizationId, int $id): bool
    {
        return DB::table('document_versions')->where('organization_id', $organizationId)->where('id', $id)->exists();
    }

    private function query(int $organizationId): Builder
    {
        return DB::table('document_versions')
            ->join('documents', 'documents.id', '=', 'document_versions.document_id')
            ->where('document_versions.organization_id', $organizationId)
            ->select(['document_versions.id', 'document_versions.document_id', 'document_versions.revision', 'documents.title']);
    }

    private function map(object $row): DocumentRevision
    {
        /** @var object{id: int|string, document_id: int|string, revision: int|string, title: string} $row */
        return new DocumentRevision((int) $row->id, (int) $row->document_id, (string) $row->title, (int) $row->revision);
    }
}
